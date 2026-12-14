<?php

namespace App\Support;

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
    public const PROMPT_TEMPLATE_VERSION = VisualGenerationInput::PROMPT_TEMPLATE_VERSION;

    public const INFERENCE_PARAMETERS = VisualGenerationInput::INFERENCE_PARAMETERS;

    private const MAX_INPUT_WIDTH = 1536;

    private const MAX_INPUT_HEIGHT = 1024;

    public static function generate(VisualGenerationInput $input): ImageResponse
    {
        self::assertInputFilesExist([$input->subjectImageRef, ...$input->garmentRefs]);

        $prompt = self::promptForTemplate($input);

        return $input->mode === 'separate'
            ? self::generateFromSeparateImages($input->garmentRefs, $input->subjectImageRef, $prompt, $input->inferenceParameters)
            : self::requestImage(
                $prompt,
                [self::stitchImages([$input->subjectImageRef, ...$input->garmentRefs])],
                $input->inferenceParameters,
            );
    }

    private static function promptForTemplate(VisualGenerationInput $input): string
    {
        return match ($input->templateVersion) {
            self::PROMPT_TEMPLATE_VERSION => self::visualGenerationV1Prompt($input),
            default => throw new InvalidArgumentException('The prompt template version is not supported.'),
        };
    }

    private static function visualGenerationV1Prompt(VisualGenerationInput $input): string
    {
        $prompt = self::sharedPrompt($input->scene, $input->subjectDescription);
        $prompt .= "\n\n".self::garmentPrompt(count($input->garmentRefs), $input->garmentAttributes);

        return $input->mode === 'separate'
            ? self::multipleImagePrompt(count($input->garmentRefs), $prompt)
            : self::singleImagePrompt(count($input->garmentRefs), $prompt);
    }

    /**
     * Generate a mannequin preview and save the composite and result under storage/app/visual-image-previews.
     *
     * @param  list<string>  $garmentRefs
     * @param  list<array<string, mixed>>  $garmentAttributes
     * @return array{composite_path: string, generated_path: string}
     */
    public static function generateAndSaveMannequinPreview(VisualGenerationInput $input): array
    {
        if ($input->scene !== 'mannequin') {
            throw new InvalidArgumentException('A mannequin preview requires a mannequin scene.');
        }

        $composite = self::stitchImages([$input->subjectImageRef, ...$input->garmentRefs]);
        $compositePath = self::saveCompositePreview($composite, 'mannequin-input');
        $generated = self::generate($input);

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
    public static function generateAndSaveTryOnPreview(VisualGenerationInput $input): array
    {
        if ($input->scene !== 'person') {
            throw new InvalidArgumentException('A try-on preview requires a person scene.');
        }

        $composite = self::stitchImages([$input->subjectImageRef, ...$input->garmentRefs]);
        $compositePath = self::saveCompositePreview($composite, 'try-on-input');
        $generated = self::generate($input);

        return [
            'composite_path' => $compositePath,
            'generated_path' => self::saveGeneratedPreview($generated, 'try-on'),
        ];
    }

    /**
     * @param  list<string>  $garmentRefs
     */
    private static function generateFromSeparateImages(array $garmentRefs, string $personRef, string $prompt, array $inferenceParameters): ImageResponse
    {
        $attachments = array_map(
            self::separateImageAttachment(...),
            [$personRef, ...$garmentRefs],
        );

        return self::requestImage($prompt, $attachments, $inferenceParameters);
    }

    private static function separateImageAttachment(string $ref): Base64Image|ImageAttachment
    {
        $contents = Storage::disk('public')->get($ref);

        if (! is_string($contents) || $contents === '') {
            throw new InvalidArgumentException('The subject or garment image is missing.');
        }

        $image = InterventionImage::decodeBinary($contents);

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
     * @param  list<array<string, mixed>>  $garmentAttributes
     */
    private static function garmentPrompt(int $garmentCount, array $garmentAttributes): string
    {
        $lines = [];

        for ($index = 0; $index < $garmentCount; $index++) {
            $attributes = $garmentAttributes[$index] ?? [];
            $confirmed = [];

            foreach (['category', 'subcategory', 'color', 'secondary_color', 'pattern'] as $field) {
                if (is_string($attributes[$field] ?? null) && trim($attributes[$field]) !== '') {
                    $confirmed[] = str_replace('_', ' ', $field).': '.self::promptDetail(str_replace('_', ' ', $attributes[$field]));
                }
            }

            $number = $index + 1;
            $lines[] = "Garment reference {$number}: confirmed attributes [".implode('; ', $confirmed).']. Apply these details only to garment '.$number.'.';
        }

        $lines[] = 'Use confirmed garment attributes as the intended identity of each item. Use the corresponding original garment photo to preserve shape, construction, coverage, and visible details.';

        return implode("\n", $lines);
    }

    private static function promptDetail(string $value): string
    {
        return mb_substr(preg_replace('/\s+/u', ' ', trim($value)) ?? '', 0, 240);
    }

    private static function sharedPrompt(string $scene, string $subjectDescription): string
    {
        $subject = 'Scene: '.$scene.'. Subject description: '.self::promptDetail($subjectDescription);

        return $subject."\n\n".<<<'PROMPT'
            Generate exactly one complete outfit image by dressing the subject in all the reference garments. Preserve the subject's identity, face or faceless mannequin head, hair if present, body shape, pose, camera view, and background. Keep a mannequin faceless when the subject is a mannequin. Replace the original clothing completely in the covered areas, including old underlayers, neckwear, and collars. Ignore people, bodies, and backgrounds in garment reference photos.

            Reproduce each garment's construction, silhouette, coverage, hem length, color, pattern, seams, and visible details. For a lower-body garment, carry its fabric continuously from the waist to its original hem, retaining the leg openings and slit positions if visible. Fabric below the photo crop continues out of frame. Output one continuous image of the dressed subject, without a collage or multiple views.
            PROMPT;
    }

    /**
     * @param  list<Base64Image|ImageAttachment>  $attachments
     * @param  array<string, mixed>  $inferenceParameters
     */
    private static function requestImage(string $prompt, array $attachments, array $inferenceParameters): ImageResponse
    {
        return Image::of($prompt)
            ->attachments($attachments)
            ->withProviderOptions($inferenceParameters)
            ->withHeaders([
                'X-Failover-Enabled' => 'true',
            ])
            ->timeout(45)
            ->generate();
    }

    /**
     * @param  list<string|null>  $refs
     */
    private static function assertInputFilesExist(array $refs): void
    {
        foreach ($refs as $ref) {
            if (! is_string($ref) || trim($ref) === '' || ! Storage::disk('public')->exists($ref)) {
                throw new InvalidArgumentException('The subject or garment image is missing.');
            }
        }
    }

    /**
     * @param  list<string>  $imageRefs
     */
    private static function stitchImages(array $imageRefs): Base64Image
    {
        if (count($imageRefs) < 2) {
            throw new InvalidArgumentException('A subject and at least one garment are required to create a composite.');
        }

        $images = array_map(function (string $ref): ImageInterface {
            $contents = Storage::disk('public')->get($ref);

            if (! is_string($contents) || $contents === '') {
                throw new InvalidArgumentException("Image reference is missing: {$ref}");
            }

            return InterventionImage::decodeBinary($contents);
        }, $imageRefs);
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
