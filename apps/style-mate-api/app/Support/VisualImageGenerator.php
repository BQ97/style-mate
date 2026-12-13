<?php

namespace App\Support;

use App\Ai\Agents\RecognitionAgent;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Format;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Laravel\Facades\Image as InterventionImage;
use InvalidArgumentException;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Files\Image as ImageAttachment;
use Laravel\Ai\Image;
use Laravel\Ai\Responses\ImageResponse;
use RuntimeException;

class VisualImageGenerator
{
    private const DEFAULT_PERSON_REF = 'man/dummy.png';

    /**
     * @param  list<array{image_ref: string, category?: ?string, subcategory?: ?string, color?: ?string, pattern?: ?string}>  $garments
     */
    public static function generate(array $garments, ?string $personRef = null, bool $retry = false): ImageResponse
    {
        if ($garments === []) {
            throw new InvalidArgumentException('At least one garment is required to generate an image.');
        }

        $personRef ??= self::DEFAULT_PERSON_REF;

        return $retry
            ? self::generateFromSeparateImages($garments, $personRef)
            : self::generateFromComposite($garments, $personRef);
    }

    /**
     * Generate a mannequin preview and save the composite and result under storage/app/visual-image-previews.
     *
     * @param  list<string>  $garmentRefs
     * @return array{composite_path: string, generated_path: string}
     */
    public static function generateAndSaveMannequinPreview(array $garmentRefs): array
    {
        $garments = array_map(fn(string $ref): array => ['image_ref' => $ref], $garmentRefs);
        $composite = self::stitchImages([self::DEFAULT_PERSON_REF, ...$garmentRefs]);
        $compositePath = self::saveCompositePreview($composite, 'mannequin-input');
        $generated = self::generate($garments);

        return [
            'composite_path' => $compositePath,
            'generated_path' => self::saveGeneratedPreview($generated, 'mannequin'),
        ];
    }

    /**
     * Generate a try-on preview and save the composite and result under storage/app/visual-image-previews.
     *
     * @param  list<string>  $garmentRefs
     * @param  list<array{category?: ?string, subcategory?: ?string, color?: ?string, pattern?: ?string}>  $garmentAttributes
     * @return array{composite_path: string, generated_path: string}
     */
    public static function generateAndSaveTryOnPreview(string $personRef, array $garmentRefs, array $garmentAttributes = [], bool $retry = false): array
    {
        $composite = self::stitchImages([$personRef, ...$garmentRefs]);
        $compositePath = self::saveCompositePreview($composite, 'try-on-input');
        $garmentAttributes = $garmentAttributes === [] ? array_map(self::recognizePreviewGarment(...), $garmentRefs) : $garmentAttributes;
        $garments = array_map(
            fn(int $index, string $ref): array => [...($garmentAttributes[$index] ?? []), 'image_ref' => $ref],
            array_keys($garmentRefs),
            $garmentRefs,
        );
        $generated = self::generate($garments, $personRef, $retry);

        return [
            'composite_path' => $compositePath,
            'generated_path' => self::saveGeneratedPreview($generated, 'try-on'),
        ];
    }

    /**
     * @param  list<array{image_ref: string, category?: ?string, subcategory?: ?string, color?: ?string, pattern?: ?string}>  $garments
     */
    private static function generateFromComposite(array $garments, string $personRef): ImageResponse
    {
        $composite = self::stitchImages([$personRef, ...array_column($garments, 'image_ref')]);

        return self::requestImage(self::singleImagePrompt($garments), [$composite]);
    }

    /**
     * @param  list<array{image_ref: string, category?: ?string, subcategory?: ?string, color?: ?string, pattern?: ?string}>  $garments
     */
    private static function generateFromSeparateImages(array $garments, string $personRef): ImageResponse
    {
        $attachments = array_map(
            fn(string $ref): ImageAttachment => ImageAttachment::fromStorage($ref, 'public'),
            [$personRef, ...array_column($garments, 'image_ref')],
        );

        return self::requestImage(self::multipleImagePrompt($garments), $attachments);
    }

    /**
     * @param  list<array{image_ref: string, category?: ?string, subcategory?: ?string, color?: ?string, pattern?: ?string}>  $garments
     */
    private static function singleImagePrompt(array $garments): string
    {
        $labels = array_map(self::garmentLabel(...), $garments);
        $layout = match (count($garments)) {
            1 => "The {$labels[0]} is in the centered right-hand reference.",
            2 => "The {$labels[0]} is in the upper-right reference and the {$labels[1]} is in the lower-right reference.",
            default => 'Read the right-hand garment grid from left to right, row by row, starting at the top: ' . implode('; ', $labels) . '.',
        };

        return self::sharedPrompt() . " The single attached image shows the subject on the left and the garment references on the right. {$layout} Treat the right-hand cells only as garment references. Do not reproduce the grid, panels, borders, or separate garment photos.";
    }

    /**
     * @param  list<array{image_ref: string, category?: ?string, subcategory?: ?string, color?: ?string, pattern?: ?string}>  $garments
     */
    private static function multipleImagePrompt(array $garments): string
    {
        $labels = array_map(
            fn(int $index, array $garment): string => 'image ' . ($index + 2) . ': ' . self::garmentLabel($garment),
            array_keys($garments),
            $garments,
        );

        return self::sharedPrompt() . ' The first attached image is the subject. Each following image is one garment reference, in this order: ' . implode('; ', $labels) . '. Use each reference once on the matching part of the subject. Do not include the garment reference photos in the output.';
    }

    private static function sharedPrompt(): string
    {
        return <<<'PROMPT'
            Generate exactly one complete outfit image by dressing the subject in all the reference garments. Preserve the subject's identity, face or faceless mannequin head, hair if present, body shape, pose, camera view, and background. Keep a mannequin faceless when the subject is a mannequin. Replace the original clothing completely in the covered areas, including old underlayers, neckwear, and collars. Ignore people, bodies, and backgrounds in garment reference photos.

            Reproduce each garment's construction, silhouette, coverage, hem length, color, pattern, seams, and visible details. For a lower-body garment, carry its fabric continuously from the waist to its original hem, retaining the leg openings and slit positions if visible. Fabric below the photo crop continues out of frame. Output one continuous image of the dressed subject, without a collage or multiple views.
            PROMPT;
    }

    /**
     * @param  list<Base64Image|ImageAttachment>  $attachments
     */
    private static function requestImage(string $prompt, array $attachments): ImageResponse
    {
        return Image::of($prompt)
            ->attachments($attachments)
            ->withProviderOptions([
                'size' => '1024x1024',
                'num_inference_steps' => 4,
                'guidance_scale' => 1,
            ])
            ->withHeaders([
                'X-Failover-Enabled' => 'true',
            ])
            ->timeout(45)
            ->generate();
    }

    /**
     * @return array{category?: ?string, subcategory?: ?string, color?: ?string, pattern?: ?string}
     */
    private static function recognizePreviewGarment(string $ref): array
    {
        try {
            $response = (new RecognitionAgent)->prompt(
                'Describe the single garment for a virtual try-on edit. In subcategory, use a concise English noun phrase naming the exact garment type, visible cut, length, and distinguishing construction. For a lower garment, identify the waist-to-hem coverage and whether the fabric forms separate legs or one continuous shape. Record color and pattern separately. Describe only what is visible in the garment, ignoring other objects and the background.',
                attachments: [ImageAttachment::fromStorage($ref, 'public')],
                timeout: 18,
            );

            return Arr::only($response->toArray()['attributes'] ?? [], ['category', 'subcategory', 'color', 'pattern']);
        } catch (AiException | HttpClientException $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * @param  array{category?: ?string, subcategory?: ?string, color?: ?string, pattern?: ?string}  $attributes
     */
    private static function garmentLabel(array $attributes): string
    {
        $type = match ($attributes['category'] ?? null) {
            'tops' => 'top',
            'bottoms' => 'lower garment',
            'outerwear' => 'outerwear',
            'dresses' => 'dress',
            'shoes' => 'footwear',
            'accessories' => 'accessory',
            default => 'garment',
        };
        $subcategory = $attributes['subcategory'] ?? null;

        $words = array_filter([
            $attributes['color'] ?? null,
            $attributes['pattern'] ?? null,
            filled($subcategory) && $subcategory !== 'other' ? $subcategory : $type,
        ], fn(?string $word): bool => filled($word) && $word !== 'other');

        return Str::squish(str_replace('_', ' ', implode(' ', $words))) ?: $type;
    }

    /**
     * @param  list<string>  $imageRefs
     */
    private static function stitchImages(array $imageRefs): Base64Image
    {
        if (count($imageRefs) < 2) {
            throw new InvalidArgumentException('A subject and at least one garment are required to create a composite.');
        }

        $images = array_map(
            fn(string $ref): ImageInterface => InterventionImage::decodeBinary(Storage::disk('public')->get($ref)),
            $imageRefs,
        );
        $canvasWidth = 1536;
        $canvasHeight = 1024;
        $canvas = InterventionImage::createImage($canvasWidth, $canvasHeight)->fill('ffffff');
        $person = array_shift($images);
        $personWidth = count($images) <= 2 ? $canvasHeight : intdiv($canvasWidth, 2);
        $person->scaleDown(width: $personWidth, height: $canvasHeight);
        $canvas->insert(
            $person,
            x: intdiv($personWidth - $person->width(), 2),
            y: intdiv($canvasHeight - $person->height(), 2),
        );
        $gridX = $personWidth;
        $gridWidth = $canvasWidth - $personWidth;

        $imageCount = count($images);
        $columns = $imageCount > 2 ? 2 : 1;
        $rows = max(1, (int) ceil($imageCount / $columns));
        $cellWidth = intdiv($gridWidth, $columns);
        $cellHeight = intdiv($canvasHeight, $rows);

        foreach ($images as $index => $image) {
            $image->scaleDown(width: $cellWidth, height: $cellHeight);
            $column = $index % $columns;
            $row = intdiv($index, $columns);
            $x = $gridX + ($column * $cellWidth) + intdiv($cellWidth - $image->width(), 2);
            $y = ($row * $cellHeight) + intdiv($cellHeight - $image->height(), 2);
            $canvas->insert($image, x: $x, y: $y);
        }

        return Base64Image::fromBase64(
            base64_encode((string) $canvas->encodeUsingFormat(Format::PNG)),
            'image/png',
        );
    }

    private static function saveGeneratedPreview(ImageResponse $response, string $name): string
    {
        $extension = match ($response->firstImage()->mime()) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };

        return self::savePreviewFile((string) $response, $name, $extension);
    }

    private static function saveCompositePreview(Base64Image $composite, string $name): string
    {
        return self::savePreviewFile($composite->content(), $name, 'png');
    }

    private static function savePreviewFile(string $contents, string $name, string $extension): string
    {
        $directory = storage_path('app/visual-image-previews');
        File::ensureDirectoryExists($directory);
        $path = $directory . '/' . $name . '-' . Str::uuid() . '.' . $extension;

        if (File::put($path, $contents) === false) {
            throw new RuntimeException('Unable to save the preview image.');
        }

        return $path;
    }
}
