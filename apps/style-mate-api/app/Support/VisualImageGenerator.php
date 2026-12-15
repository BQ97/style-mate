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

    public const MANNEQUIN_PROMPT_TEMPLATE_VERSION = VisualGenerationInput::MANNEQUIN_PROMPT_TEMPLATE_VERSION;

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
            self::MANNEQUIN_PROMPT_TEMPLATE_VERSION => self::visualGenerationV4Prompt($input),
            self::PROMPT_TEMPLATE_VERSION => self::visualGenerationV3Prompt($input),
            VisualGenerationInput::PREVIOUS_PROMPT_TEMPLATE_VERSION => self::visualGenerationV2Prompt($input),
            VisualGenerationInput::LEGACY_PROMPT_TEMPLATE_VERSION => self::visualGenerationV1Prompt($input),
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

    private static function visualGenerationV2Prompt(VisualGenerationInput $input): string
    {
        $prompt = self::replacementPrompt($input->scene, $input->subjectDescription);
        $prompt .= "\n\n".self::replacementGarmentPrompt(count($input->garmentRefs), $input->garmentAttributes);

        return $input->mode === 'separate'
            ? self::separateReplacementPrompt(count($input->garmentRefs), $prompt)
            : self::compositeReplacementPrompt(count($input->garmentRefs), $prompt);
    }

    private static function visualGenerationV3Prompt(VisualGenerationInput $input): string
    {
        $prompt = self::replacementPrompt($input->scene, self::chineseSubjectDescription($input->subjectDescription));
        $prompt .= "\n\n".self::replacementGarmentPrompt(count($input->garmentRefs), $input->garmentAttributes, true);

        return $input->mode === 'separate'
            ? self::separateReplacementPrompt(count($input->garmentRefs), $prompt)
            : self::compositeReplacementPrompt(count($input->garmentRefs), $prompt);
    }

    private static function visualGenerationV4Prompt(VisualGenerationInput $input): string
    {
        $garmentCount = count($input->garmentRefs);
        $hasOuterwear = false;
        $innerIndex = null;

        foreach ($input->garmentAttributes as $index => $attributes) {
            if (($attributes['category'] ?? null) === 'outerwear') {
                $hasOuterwear = true;
            }

            if ($innerIndex === null && in_array($attributes['category'] ?? null, ['tops', 'dresses'], true)) {
                $innerIndex = $index + 1;
            }
        }

        $subject = $input->scene === 'mannequin' ? '白色无面假人' : '真人';
        $references = [];
        $wearInstructions = [];

        foreach ($input->garmentAttributes as $index => $attributes) {
            $number = $index + 1;
            $description = self::conciseGarmentDescription($attributes);
            $references[] = "{$number} {$description}（".self::conciseGarmentRole($attributes, $hasOuterwear).'）';
            $wearInstructions[] = self::conciseGarmentWearInstruction($attributes, $number, $innerIndex, $hasOuterwear);
        }

        $referenceLine = $input->mode === 'separate'
            ? "第一张参考图是{$subject}，后续参考图依次是：".implode('；', $references).'。'
            : "参考图左侧是{$subject}，右侧{$garmentCount}个格子按行从左到右、从上到下依次是：".implode('；', $references).'。';
        $sceneLine = $input->scene === 'mannequin'
            ? '只生成一张图，画面里只有一个正面站立的假人，不要背面或侧面，不要左右拼图。'
            : '只生成一张图，画面里只有一个主体，保留真人的面部、发型、体型、姿态、镜头视角和背景，不要左右拼图。';
        $wearLine = "主体同时穿上{$garmentCount}件：".implode('；', $wearInstructions).'。';
        $preservation = $input->scene === 'mannequin'
            ? '保留假人无面、姿态、全身构图和浅色背景。'
            : '保留真人的面部、发型、体型、姿态、镜头视角和背景。';
        $constraintLine = "全部{$garmentCount}件衣物都必须出现，不能遗漏，不能多出其他衣物；保留每件参考图的结构、颜色、图案和细节；不能出现参考图网格、白色底或单独平铺的衣物。{$preservation}";

        $lines = [$referenceLine, $sceneLine, $wearLine, $constraintLine];
        $lines[] = '主体描述：'.self::promptDetail(self::chineseSubjectDescription($input->subjectDescription)).'。';

        return implode("\n", $lines);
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
        return $prompt."\n附图中左侧是主体，右侧是衣物参考。".self::compositeLayout($garmentCount).'右侧单元格只作为衣物参考，不得复现网格、分区、边框或单独的衣物照片。';
    }

    private static function compositeReplacementPrompt(int $garmentCount, string $prompt): string
    {
        return $prompt."\n附图中左侧是主体，右侧是衣物参考。".self::compositeLayout($garmentCount).'右侧每个单元格中的衣物都要实际穿到主体身上；输出中只出现穿在主体身上的衣物，不得复现网格、分区、边框、白色底或单独摆放的衣物照片。';
    }

    private static function compositeLayout(int $garmentCount): string
    {
        return match ($garmentCount) {
            1 => '衣物参考 1 位于右侧居中区域。',
            2 => '衣物参考 1 位于右上区域，衣物参考 2 位于右下区域。',
            3 => '衣物参考 1 位于右侧网格左上，衣物参考 2 位于右侧网格右上，衣物参考 3 位于右侧网格左下。',
            4 => '衣物参考 1 位于右侧网格左上，衣物参考 2 位于右侧网格右上，衣物参考 3 位于右侧网格左下，衣物参考 4 位于右侧网格右下。',
            default => '从左到右、从上到下逐行读取右侧衣物参考网格，每件衣物只使用一次。',
        };
    }

    private static function multipleImagePrompt(int $garmentCount, string $prompt): string
    {
        return $prompt."\n第一张附件是主体，后续 {$garmentCount} 张附件按顺序分别是衣物参考。每件衣物只在主体对应部位使用一次，不得在输出中包含衣物参考照片。";
    }

    private static function separateReplacementPrompt(int $garmentCount, string $prompt): string
    {
        return $prompt."\n第一张附件是主体，后续 {$garmentCount} 张附件按顺序分别是衣物参考。每件衣物只在主体对应部位穿着一次；输出中只出现穿在主体身上的衣物，不得包含参考照片、白色底或网格。";
    }

    private static function replacementPrompt(string $scene, string $subjectDescription): string
    {
        $sceneName = match ($scene) {
            'mannequin' => '假人',
            'person' => '真人',
            default => $scene,
        };
        $subject = '场景：'.$sceneName.'。主体描述：'.self::promptDetail($subjectDescription);

        return $subject."\n\n".<<<'PROMPT'
            任务：换装。把主体身上的原有服装替换为全部衣物参考中的衣物，生成且仅生成一张完整穿搭图，展示主体穿着这些衣物的效果。每一件参考衣物都必须实际穿在主体身上，不能只作为风格参考，也不能保留原有服装。

            保留主体身份、真人面部或无面部假人头部、发型（如有）、体型、姿态、镜头视角和背景；主体为假人时保持无面部。原有服装必须被完全替换，参考衣物覆盖到的部位不得残留原有衣物；参考图未包含的部位保持主体原样。忽略衣物参考图中的人物、身体、背景、白色底、网格以及非衣物的标签文字；衣物本身的印花和文字标识必须保留。

            每件衣物必须逐件对应：保留其结构、轮廓、覆盖范围、下摆长度、颜色、图案、材质、缝线、文字标识和可见细节，不同衣物之间的颜色、图案、文字和属性不得串用。同时穿着内搭和外套时，内搭必须从外套中露出并保持可辨认；内搭的印花、文字、袖口图案只能出现在内搭上，不得复制到外套上；内搭的袖口被外套遮住时，不要为了展示图案把内搭图案移到外套上。下装应从腰部连续延伸至参考图所示的下摆长度，保留裤腿、裙摆或开衩等对应结构；半身裙必须保持裙摆轮廓，不得画成裤子；丝袜应按参考图穿在腿部，覆盖腿部至脚部，不得遗漏，不得画成下装裤子或鞋子；照片裁切之外的下装面料自然延伸出画面。输出一张连续的穿搭主体图，不得使用拼图或多视角。
            PROMPT;
    }

    /**
     * @param  list<array<string, mixed>>  $garmentAttributes
     */
    private static function replacementGarmentPrompt(int $garmentCount, array $garmentAttributes, bool $useChineseValues = false): string
    {
        $lines = [];
        $roles = [];

        for ($index = 0; $index < $garmentCount; $index++) {
            $attributes = $garmentAttributes[$index] ?? [];
            $confirmed = [];

            foreach (['category', 'subcategory', 'color', 'secondary_color', 'pattern'] as $field) {
                if (is_string($attributes[$field] ?? null) && trim($attributes[$field]) !== '') {
                    $fieldName = match ($field) {
                        'category' => '类别',
                        'subcategory' => '子类别',
                        'color' => '主色',
                        'secondary_color' => '辅色（点缀色）',
                        'pattern' => '图案',
                    };
                    $value = $useChineseValues
                        ? self::chineseAttributeValue($field, $attributes[$field])
                        : str_replace('_', ' ', $attributes[$field]);
                    $confirmed[] = $fieldName.': '.self::promptDetail($value);
                }
            }

            $number = $index + 1;
            $line = "衣物参考 {$number}：已确认属性 [".implode('；', $confirmed).']。这些属性只应用于第 '.$number.' 件衣物。';

            if (! is_string($attributes['color'] ?? null) || trim($attributes['color']) === '') {
                $line .= '主色未提供，以对应参考图为准；辅色不能替代主色。';
            }

            $lines[] = $line;

            if (($role = self::garmentRole($attributes, $number)) !== null) {
                $roles[] = $role;
            }
        }

        $lines[] = '未列出的属性以对应原始衣物照片为准，并依据参考图保留版型、结构、覆盖范围和可见细节。';

        if ($roles !== []) {
            $lines[] = '穿着层次：'.implode('；', $roles).'。全部 '.$garmentCount.' 件衣物同时穿上，不得遗漏，并确保每件衣物在结果中可辨认。';
        }

        return implode("\n", $lines);
    }

    private static function chineseAttributeValue(string $field, string $value): string
    {
        $normalized = preg_replace('/\s+/u', ' ', str_replace(['_', '-'], ' ', strtolower(trim($value)))) ?? '';
        $labels = match ($field) {
            'category' => [
                'tops' => '上衣', 'bottoms' => '下装', 'outerwear' => '外套',
                'dresses' => '连衣裙', 'shoes' => '鞋', 'accessories' => '配饰', 'other' => '其他',
            ],
            'subcategory' => [
                'hoodie' => '连帽衫', 'track jacket' => '运动外套', 'jeans' => '牛仔裤',
                'flared jeans' => '喇叭牛仔裤', 'coat' => '外套',
                'off shoulder blouse' => '露肩上衣', 'blouse' => '衬衫上衣',
                'shirt' => '衬衫', 't shirt' => 'T恤', 'sweater' => '毛衣',
                'cardigan' => '开衫', 'windbreaker' => '防风外套',
                'hooded windbreaker' => '连帽防风外套',
                'pants' => '裤子', 'trousers' => '裤子', 'shorts' => '短裤',
                'leggings' => '打底裤', 'skirt' => '半身裙',
                'mini skirt' => '迷你半身裙', 'midi skirt' => '中长半身裙',
                'maxi skirt' => '长半身裙', 'dress' => '连衣裙',
                'stockings' => '丝袜', 'tights' => '连裤袜', 'pantyhose' => '连裤袜',
            ],
            'color', 'secondary_color' => [
                'black' => '黑色', 'white' => '白色', 'gray' => '灰色', 'grey' => '灰色',
                'red' => '红色', 'orange' => '橙色', 'yellow' => '黄色', 'green' => '绿色',
                'blue' => '蓝色', 'purple' => '紫色', 'pink' => '粉色', 'brown' => '棕色',
                'beige' => '米色', 'navy' => '藏蓝色', 'other' => '其他',
            ],
            'pattern' => [
                'solid' => '纯色', 'striped' => '条纹', 'plaid' => '格纹',
                'polka dot' => '波点', 'floral' => '花卉', 'geometric' => '几何图案',
                'animal' => '动物纹', 'logo' => '标识图案', 'other' => '其他',
            ],
            default => [],
        };

        return $labels[$normalized] ?? (preg_match('/[a-z]/i', $value) === 1 ? '以参考图为准' : $value);
    }

    private static function chineseSubjectDescription(string $description): string
    {
        return preg_replace_callback('/[^；。]+/u', function (array $matches): string {
            $segment = $matches[0];

            if (preg_match('/[a-z]/i', $segment) !== 1) {
                return $segment;
            }

            if (preg_match('/^(\s*[\p{Han}]+[：:])/u', $segment, $label) === 1) {
                return $label[1].'以主体照片为准';
            }

            return '以主体照片为准';
        }, $description) ?? '以主体照片为准';
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function conciseGarmentDescription(array $attributes): string
    {
        $parts = [];

        foreach (['color', 'pattern'] as $field) {
            $value = $attributes[$field] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $label = self::chineseAttributeValue($field, $value);

                if ($label !== '以参考图为准' && $label !== '纯色') {
                    $parts[] = $label;
                }
            }
        }

        $subcategory = $attributes['subcategory'] ?? null;
        $hasSubcategory = false;

        if (is_string($subcategory) && trim($subcategory) !== '') {
            $label = self::chineseAttributeValue('subcategory', $subcategory);

            if ($label !== '以参考图为准') {
                $parts[] = $label;
                $hasSubcategory = true;
            }
        }

        if (! $hasSubcategory) {
            $category = $attributes['category'] ?? null;

            if (is_string($category) && trim($category) !== '') {
                $label = self::chineseAttributeValue('category', $category);

                if ($label !== '以参考图为准') {
                    $parts[] = $label;
                }
            }
        }

        return $parts === [] ? '衣物' : implode('', $parts);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function conciseGarmentRole(array $attributes, bool $hasOuterwear): string
    {
        $category = $attributes['category'] ?? null;
        $subcategory = is_string($attributes['subcategory'] ?? null) ? $attributes['subcategory'] : '';

        if (self::matchesSubcategory($subcategory, ['stocking', 'stockings', 'tights', 'pantyhose', 'hosiery', '丝袜', '裤袜', '长筒袜', '连裤袜', '打底袜'])) {
            return '腿部';
        }

        if ($category === 'bottoms') {
            return '下装';
        }

        if ($category === 'tops') {
            return $hasOuterwear ? '内搭' : '上衣';
        }

        return match ($category) {
            'outerwear' => '外套',
            'dresses' => '连衣裙',
            'shoes' => '鞋',
            'accessories' => '配饰',
            default => '衣物',
        };
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function conciseGarmentWearInstruction(array $attributes, int $number, ?int $innerIndex, bool $hasOuterwear): string
    {
        $description = self::conciseGarmentDescription($attributes);
        $prefix = "第{$number}件{$description}";
        $category = $attributes['category'] ?? null;
        $subcategory = is_string($attributes['subcategory'] ?? null) ? $attributes['subcategory'] : '';

        if (self::matchesSubcategory($subcategory, ['stocking', 'stockings', 'tights', 'pantyhose', 'hosiery', '丝袜', '裤袜', '长筒袜', '连裤袜', '打底袜'])) {
            return $prefix.'穿在腿部和脚部';
        }

        if ($category === 'bottoms') {
            if (self::matchesSubcategory($subcategory, ['skirt', 'skirts', 'miniskirt', 'midiskirt', 'maxiskirt', '半身裙'])) {
                return $prefix.'穿在下身，保持裙摆，不是裤子';
            }

            if (self::matchesSubcategory($subcategory, ['pant', 'pants', 'trouser', 'trousers', 'jeans', 'shorts', 'leggings', 'slacks', 'chinos', 'joggers', 'sweatpants', 'culottes'])) {
                return $prefix.'穿在下身，保持裤腿和裤脚';
            }

            return $prefix.'穿在下身';
        }

        return match ($category) {
            'outerwear' => $prefix.'敞开穿在最外层，双臂穿进外套袖子'.($innerIndex !== null ? "，露出第{$innerIndex}件的领口或胸前细节" : ''),
            'tops' => $prefix.($hasOuterwear ? '穿在里层，作为内搭' : '穿在上身'),
            'dresses' => $prefix.'穿在身上，覆盖上下身',
            'shoes' => $prefix.'穿在脚上',
            'accessories' => $prefix.'佩戴在对应部位',
            default => $prefix.'按参考图穿在对应部位',
        };
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function garmentRole(array $attributes, int $number): ?string
    {
        $category = $attributes['category'] ?? null;
        $subcategory = is_string($attributes['subcategory'] ?? null) ? $attributes['subcategory'] : '';

        if (self::matchesSubcategory($subcategory, ['stocking', 'stockings', 'tights', 'pantyhose', 'hosiery', '丝袜', '裤袜', '长筒袜', '连裤袜', '打底袜'])) {
            return "第 {$number} 件是丝袜，穿在腿部，按参考图覆盖腿部至脚部，替换原有袜子或打底，不得遗漏，不得画成下装裤子或鞋子";
        }

        if ($category === 'bottoms') {
            if (self::matchesSubcategory($subcategory, ['skirt', 'skirts', 'miniskirt', 'midiskirt', 'maxiskirt', '半身裙'])) {
                return "第 {$number} 件是半身裙，穿在下身，替换原有下装；保持参考图的腰线、裙长和裙摆轮廓，不得画成裤子";
            }

            if (self::matchesSubcategory($subcategory, ['pant', 'pants', 'trouser', 'trousers', 'jeans', 'shorts', 'leggings', 'slacks', 'chinos', 'joggers', 'sweatpants', 'culottes'])) {
                return "第 {$number} 件是裤子，穿在下身，替换原有下装；保持参考图的腰部、裤腿和裤脚结构";
            }

            return "第 {$number} 件是下装，穿在下身，替换原有下装；按参考图区分裙装或裤装";
        }

        return match ($category) {
            'outerwear' => "第 {$number} 件是外套，穿在最外层上身，替换原有上身服装；若有上衣则覆盖在上衣外面，并保持参考图的开合状态：参考图敞开时不得拉合，要露出内搭的帽子、领口和胸前细节",
            'tops' => "第 {$number} 件是上衣，穿在上身，替换原有上身服装；若有外套则穿在外套里面，露出帽子、领口、胸前图案或下摆",
            'bottoms' => "第 {$number} 件是下装，穿在下身，替换原有下装",
            'dresses' => "第 {$number} 件是连衣裙，覆盖上身至下身，替换原有上下装",
            'shoes' => "第 {$number} 件是鞋，穿在脚上，替换原有鞋子",
            'accessories' => "第 {$number} 件是配饰，佩戴在对应部位",
            'other' => "第 {$number} 件按参考图穿在对应部位",
            default => null,
        };
    }

    /**
     * @param  list<string>  $tokens
     */
    private static function matchesSubcategory(string $subcategory, array $tokens): bool
    {
        $normalized = mb_strtolower($subcategory);

        foreach ($tokens as $token) {
            if (str_contains($normalized, $token)) {
                return true;
            }
        }

        return false;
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
