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
            1 => '衣物参考 1 位于右侧居中区域。',
            2 => '衣物参考 1 位于右上区域，衣物参考 2 位于右下区域。',
            3 => '衣物参考 1 位于右侧网格左上，衣物参考 2 位于右侧网格右上，衣物参考 3 位于右侧网格左下。',
            4 => '衣物参考 1 位于右侧网格左上，衣物参考 2 位于右侧网格右上，衣物参考 3 位于右侧网格左下，衣物参考 4 位于右侧网格右下。',
            default => '从左到右、从上到下逐行读取右侧衣物参考网格，每件衣物只使用一次。',
        };

        return $prompt."\n附图中左侧是主体，右侧是衣物参考。{$layout}右侧单元格只作为衣物参考，不得复现网格、分区、边框或单独的衣物照片。";
    }

    private static function multipleImagePrompt(int $garmentCount, string $prompt): string
    {
        return $prompt."\n第一张附件是主体，后续 {$garmentCount} 张附件按顺序分别是衣物参考。每件衣物只在主体对应部位使用一次，不得在输出中包含衣物参考照片。";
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
                    $fieldName = match ($field) {
                        'category' => '类别',
                        'subcategory' => '子类别',
                        'color' => '主色',
                        'secondary_color' => '辅色',
                        'pattern' => '图案',
                    };
                    $value = str_replace('_', ' ', $attributes[$field]);
                    $confirmed[] = $fieldName.': '.self::promptDetail($value);
                }
            }

            $number = $index + 1;
            $lines[] = "衣物参考 {$number}：已确认属性 [".implode('；', $confirmed).' ]。这些属性只应用于第 '.$number.' 件衣物。';
        }

        $lines[] = '将已确认属性作为每件衣物的目标特征，并依据对应原始衣物照片保留版型、结构、覆盖范围和可见细节。';

        return implode("\n", $lines);
    }

    private static function promptDetail(string $value): string
    {
        return mb_substr(preg_replace('/\s+/u', ' ', trim($value)) ?? '', 0, 240);
    }

    private static function sharedPrompt(string $scene, string $subjectDescription): string
    {
        $sceneName = match ($scene) {
            'mannequin' => '假人',
            'person' => '真人',
            default => $scene,
        };
        $subject = '场景：'.$sceneName.'。主体描述：'.self::promptDetail($subjectDescription);

        return $subject."\n\n".<<<'PROMPT'
            使用全部衣物参考为主体生成且仅生成一张完整穿搭图。保留主体身份、真人面部或无面部假人头部、发型（如有）、体型、姿态、镜头视角和背景；主体为假人时保持无面部。完全替换被覆盖区域的原有服装，包括旧内层、领巾和领口。忽略衣物参考照片中的人物、身体和背景。

            保留每件衣物的结构、轮廓、覆盖范围、下摆长度、颜色、图案、缝线和可见细节。下装应从腰部连续延伸至原始下摆，并保留可见裤脚开口或开衩位置；照片裁切之外的下装面料自然延伸出画面。输出一张连续的穿搭主体图，不得使用拼图或多视角。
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
