<?php

namespace App\Support;

use App\Ai\Agents\VisualContextAgent;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Format;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Laravel\Facades\Image as InterventionImage;
use InvalidArgumentException;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Files\Image as ImageAttachment;
use Laravel\Ai\Image;
use Laravel\Ai\Responses\ImageResponse;
use RuntimeException;

class VisualImageGenerator
{
    private const DEFAULT_PERSON_REF = 'man/dummy.png';

    private const MAX_INPUT_WIDTH = 1536;

    private const MAX_INPUT_HEIGHT = 1024;

    /**
     * @param  list<string>  $garmentRefs
     * @param  list<array<string, mixed>>  $garmentAttributes
     */
    public static function generate(array $garmentRefs, ?string $personRef = null, bool $retry = false, array $garmentAttributes = []): ImageResponse
    {
        if ($garmentRefs === []) {
            throw new InvalidArgumentException('At least one garment is required to generate an image.');
        }

        if ($garmentAttributes !== [] && count($garmentAttributes) !== count($garmentRefs)) {
            throw new InvalidArgumentException('Garment attributes must match the reference image order.');
        }

        $personRef ??= self::DEFAULT_PERSON_REF;
        $composite = self::stitchImages([$personRef, ...$garmentRefs]);
        $context = self::analyzeContext($composite, count($garmentRefs));
        $prompt = self::sharedPrompt()."\n\n".self::contextPrompt($context, $garmentAttributes);

        return $retry
            ? self::generateFromSeparateImages($garmentRefs, $personRef, self::multipleImagePrompt(count($garmentRefs), $prompt))
            : self::requestImage(self::singleImagePrompt(count($garmentRefs), $prompt), [$composite]);
    }

    /**
     * Generate a mannequin preview and save the composite and result under storage/app/visual-image-previews.
     *
     * @param  list<string>  $garmentRefs
     * @param  list<array<string, mixed>>  $garmentAttributes
     * @return array{composite_path: string, generated_path: string}
     */
    public static function generateAndSaveMannequinPreview(array $garmentRefs, array $garmentAttributes = []): array
    {
        $composite = self::stitchImages([self::DEFAULT_PERSON_REF, ...$garmentRefs]);
        $compositePath = self::saveCompositePreview($composite, 'mannequin-input');
        $generated = self::generate($garmentRefs, garmentAttributes: $garmentAttributes);

        return [
            'composite_path' => $compositePath,
            'generated_path' => self::saveGeneratedPreview($generated, 'mannequin'),
        ];
    }

    /**
     * Generate a try-on preview and save the composite and result under storage/app/visual-image-previews.
     *
     * @param  list<string>  $garmentRefs
     * @param  list<array<string, mixed>>  $garmentAttributes
     * @return array{composite_path: string, generated_path: string}
     */
    public static function generateAndSaveTryOnPreview(string $personRef, array $garmentRefs, bool $retry = false, array $garmentAttributes = []): array
    {
        $composite = self::stitchImages([$personRef, ...$garmentRefs]);
        $compositePath = self::saveCompositePreview($composite, 'try-on-input');
        $generated = self::generate($garmentRefs, $personRef, $retry, $garmentAttributes);

        return [
            'composite_path' => $compositePath,
            'generated_path' => self::saveGeneratedPreview($generated, 'try-on'),
        ];
    }

    /**
     * @param  list<string>  $garmentRefs
     */
    private static function generateFromSeparateImages(array $garmentRefs, string $personRef, string $prompt): ImageResponse
    {
        $attachments = array_map(
            self::separateImageAttachment(...),
            [$personRef, ...$garmentRefs],
        );

        return self::requestImage($prompt, $attachments);
    }

    private static function separateImageAttachment(string $ref): Base64Image|ImageAttachment
    {
        $image = InterventionImage::decodeBinary(Storage::disk('public')->get($ref));

        if ($image->width() <= self::MAX_INPUT_WIDTH && $image->height() <= self::MAX_INPUT_HEIGHT) {
            return ImageAttachment::fromStorage($ref, 'public');
        }

        $image->scaleDown(width: self::MAX_INPUT_WIDTH, height: self::MAX_INPUT_HEIGHT);

        return Base64Image::fromBase64(
            base64_encode((string) $image->encodeUsingFormat(Format::PNG)),
            'image/png',
        );
    }

    private static function singleImagePrompt(int $garmentCount, string $prompt): string
    {
        $layout = match ($garmentCount) {
            1 => 'Use the garment in the centered right-hand reference.',
            2 => 'Use the garment in the upper-right reference and the garment in the lower-right reference.',
            default => 'Read the right-hand garment grid from left to right, row by row, starting at the top. Use every garment once.',
        };

        return $prompt." The single attached image shows the subject on the left and the garment references on the right. {$layout} Treat the right-hand cells only as garment references. Do not reproduce the grid, panels, borders, or separate garment photos.";
    }

    private static function multipleImagePrompt(int $garmentCount, string $prompt): string
    {
        return $prompt." The first attached image is the subject. The following {$garmentCount} images are individual garment references, in attachment order. Use each garment once on the matching part of the subject. Do not include the garment reference photos in the output.";
    }

    /**
     * @return array{subject: string, garments: list<array{type: string, color: string, construction: string, coverage: string}>}
     */
    private static function analyzeContext(Base64Image $composite, int $garmentCount): array
    {
        $layout = match ($garmentCount) {
            1 => 'One garment is centered on the right.',
            2 => 'Two garments are stacked on the right, top then bottom.',
            default => 'The garments form a right-hand grid, read left to right and top to bottom.',
        };
        $response = (new VisualContextAgent)->prompt(
            "Describe the subject and all {$garmentCount} garment references in this image. {$layout}",
            attachments: [$composite],
            timeout: 25,
        )->toArray();

        if (! is_string($response['subject'] ?? null)
            || ! is_array($response['garments'] ?? null)
            || count($response['garments']) !== $garmentCount) {
            throw new RuntimeException('Visual context analysis did not match the garment references.');
        }

        foreach ($response['garments'] as $garment) {
            if (! is_array($garment)) {
                throw new RuntimeException('Visual context analysis returned an invalid garment.');
            }

            foreach (['type', 'color', 'construction', 'coverage'] as $field) {
                if (! is_string($garment[$field] ?? null)) {
                    throw new RuntimeException('Visual context analysis returned an invalid garment detail.');
                }
            }
        }

        return $response;
    }

    /**
     * @param  array{subject: string, garments: list<array{type: string, color: string, construction: string, coverage: string}>}  $context
     * @param  list<array<string, mixed>>  $garmentAttributes
     */
    private static function contextPrompt(array $context, array $garmentAttributes): string
    {
        $lines = ['Current subject and scene: '.self::promptDetail($context['subject'])];

        foreach ($context['garments'] as $index => $visual) {
            $attributes = $garmentAttributes[$index] ?? [];
            $confirmed = [];

            foreach (['category', 'subcategory', 'color', 'secondary_color', 'pattern'] as $field) {
                if (is_string($attributes[$field] ?? null) && trim($attributes[$field]) !== '') {
                    $confirmed[] = str_replace('_', ' ', $field).': '.self::promptDetail(str_replace('_', ' ', $attributes[$field]));
                }
            }

            $observed = [];

            foreach (['type', 'color', 'construction', 'coverage'] as $field) {
                if (trim($visual[$field]) !== '') {
                    $observed[] = $field.': '.self::promptDetail($visual[$field]);
                }
            }

            $number = $index + 1;
            $lines[] = "Garment reference {$number}: confirmed attributes [".implode('; ', $confirmed).']; visible details ['.implode('; ', $observed).']. Apply these details only to garment '.$number.'.';
        }

        $lines[] = 'Use confirmed garment attributes as the intended identity of each item. Use the corresponding visual details to preserve its actual shape and coverage. If an attribute conflicts with a visible feature, follow the reference image for the visible feature. Preserve the described subject pose and original scene.';

        return implode("\n", $lines);
    }

    private static function promptDetail(string $value): string
    {
        return mb_substr(preg_replace('/\s+/u', ' ', trim($value)) ?? '', 0, 240);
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
     * @param  list<string>  $imageRefs
     */
    private static function stitchImages(array $imageRefs): Base64Image
    {
        if (count($imageRefs) < 2) {
            throw new InvalidArgumentException('A subject and at least one garment are required to create a composite.');
        }

        $images = array_map(
            fn (string $ref): ImageInterface => InterventionImage::decodeBinary(Storage::disk('public')->get($ref)),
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
        $path = $directory.'/'.$name.'-'.Str::uuid().'.'.$extension;

        if (File::put($path, $contents) === false) {
            throw new RuntimeException('Unable to save the preview image.');
        }

        return $path;
    }
}
