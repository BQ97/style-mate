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
    /**
     * 提示词要求模型只生成一张完整的无脸假人穿搭图，把拼图各区域仅作为衣物参考，不复刻参考拼图，并保留衣物颜色、版型和细节。
     *
     * @param  list<string>  $garmentRefs
     */
    public static function generateMannequin(array $garmentRefs): ImageResponse
    {
        return self::generateMannequinFromComposite(self::stitchImages($garmentRefs));
    }

    /**
     * @param  list<string>  $garmentRefs
     * @param  list<array{category?: ?string, subcategory?: ?string, color?: ?string, pattern?: ?string}>  $garmentAttributes
     */
    public static function generateTryOn(string $personRef, array $garmentRefs, array $garmentAttributes = []): ImageResponse
    {
        $composite = self::stitchImages([$personRef, ...$garmentRefs], hasPerson: true, emphasizePerson: array_filter($garmentAttributes) !== []);

        return self::generateTryOnFromComposite($composite, count($garmentRefs), $garmentAttributes);
    }

    /**
     * Generate a mannequin preview and save the composite and result under storage/app/visual-image-previews.
     *
     * @param  list<string>  $garmentRefs
     * @return array{composite_path: string, generated_path: string}
     */
    public static function generateAndSaveMannequinPreview(array $garmentRefs): array
    {
        $composite = self::stitchImages($garmentRefs);
        $compositePath = self::saveCompositePreview($composite, 'mannequin-input');
        $generated = self::generateMannequinFromComposite($composite);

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
    public static function generateAndSaveTryOnPreview(string $personRef, array $garmentRefs, array $garmentAttributes = []): array
    {
        $composite = self::stitchImages([$personRef, ...$garmentRefs], hasPerson: true, emphasizePerson: true);
        $compositePath = self::saveCompositePreview($composite, 'try-on-input');
        $garmentAttributes = $garmentAttributes === [] ? array_map(self::recognizePreviewGarment(...), $garmentRefs) : $garmentAttributes;
        $generated = self::generateTryOnFromComposite($composite, count($garmentRefs), $garmentAttributes);

        return [
            'composite_path' => $compositePath,
            'generated_path' => self::saveGeneratedPreview($generated, 'try-on'),
        ];
    }

    private static function generateMannequinFromComposite(Base64Image $composite): ImageResponse
    {
        return Image::of('Generate exactly one complete outfit image showing a single faceless retail mannequin wearing all garments from the attached garment-reference grid. Treat each grid cell only as a garment reference; ignore any people, bodies, or backgrounds appearing in the garment photos. Create one continuous, full-body scene with all garments combined into one coordinated outfit. Preserve each garment\'s colors, silhouette, and details. Do not reproduce the reference grid or show a collage, panels, borders, dividers, separate garment photos, or multiple views. Do not depict a real person.')
            ->attachments([$composite])
            ->withHeaders([
                'X-Failover-Enabled' => 'true',
            ])
            ->withProviderOptions([
                'size' => '512x512',
                'num_inference_steps' => 4,
                'guidance_scale' => 1,
                'seed' => 0,
            ])
            ->timeout(45)
            ->generate();
    }

    /**
     * @param  list<array{category?: ?string, subcategory?: ?string, color?: ?string, pattern?: ?string}>  $garmentAttributes
     */
    private static function generateTryOnFromComposite(Base64Image $composite, int $garmentCount, array $garmentAttributes): ImageResponse
    {
        $labels = array_map(self::garmentLabel(...), array_pad(array_slice($garmentAttributes, 0, $garmentCount), $garmentCount, []));
        $referenceLayout = match ($garmentCount) {
            0 => 'Preserve the original clothing.',
            1 => "Dress the person in the {$labels[0]} from the centered right-hand reference.",
            2 => array_filter($garmentAttributes) === []
                ? "Transfer each garment once, from its own reference cell onto the matching part of the person's body."
                : "Dress the person in the {$labels[0]} from the upper-right reference and the {$labels[1]} from the lower-right reference.",
            default => 'Read the two-column garment grid on the right from left to right, row by row, starting at the top. '
                . 'Dress the person in every garment in that order: ' . implode('; ', $labels) . '.',
        };

        return Image::of(<<<PROMPT
            Edit the left-hand photograph into a single virtual try-on photo. Keep the same person, face, hair, body shape, pose, camera view and background from the left-hand photograph. Replace the original outfit in the covered areas with the actual garments from the right-hand reference photos. {$referenceLayout}

            Reproduce each reference garment's construction, silhouette, coverage, hem length, and color exactly. For a lower-body reference, carry its fabric continuously from the waist to its original hem positions. Retain the reference's exact leg openings and all fabric covering the legs, and preserve its original seams and slit positions if visible. Any portion that falls below the photo crop continues out of frame.

            Remove the old clothing completely in the replaced areas, including any visible underlayers, neckwear and collars belonging to the old outfit. The final frame contains only the edited left-hand photograph. The right-hand images are garment references only.
            PROMPT)
            ->attachments([$composite])
            ->withProviderOptions([
                'size' => '1024x1024',
                'num_inference_steps' => 4,
                'guidance_scale' => 1,
                'seed' => 0,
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
    private static function stitchImages(array $imageRefs, bool $hasPerson = false, bool $emphasizePerson = false): Base64Image
    {
        if ($imageRefs === []) {
            throw new InvalidArgumentException('At least one image reference is required to create a composite.');
        }

        $images = array_map(
            fn(string $ref): ImageInterface => InterventionImage::decodeBinary(Storage::disk('public')->get($ref)),
            $imageRefs,
        );
        $canvasWidth = 1536;
        $canvasHeight = 1024;
        $canvas = InterventionImage::createImage($canvasWidth, $canvasHeight)->fill('ffffff');
        $gridX = 0;
        $gridWidth = $canvasWidth;

        if ($hasPerson) {
            $person = array_shift($images);
            $personWidth = intdiv($canvasWidth, 2);

            if ($emphasizePerson && count($images) <= 2) {
                $personWidth = $canvasHeight;
                $person->scale(width: $personWidth, height: $canvasHeight);
            } else {
                $person->scaleDown(width: $personWidth, height: $canvasHeight);
            }

            $canvas->insert(
                $person,
                x: intdiv($personWidth - $person->width(), 2),
                y: intdiv($canvasHeight - $person->height(), 2),
            );
            $gridX = $personWidth;
            $gridWidth = $canvasWidth - $personWidth;
        }

        $imageCount = count($images);
        $columns = $hasPerson ? ($imageCount > 2 ? 2 : 1) : ($imageCount > 2 ? 2 : max(1, $imageCount));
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
