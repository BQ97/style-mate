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

        if (self::usesSplitLongSkirtLayout($input)) {
            return self::requestImage(
                $prompt,
                self::splitLongSkirtAttachments($input),
                $input->inferenceParameters,
            );
        }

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
        $prompt = self::replacementV2Prompt($input->scene, $input->subjectDescription);
        $prompt .= "\n\n".self::replacementGarmentPrompt(count($input->garmentRefs), $input->garmentAttributes);

        return $input->mode === 'separate'
            ? self::separateReplacementPrompt(count($input->garmentRefs), $prompt)
            : self::compositeReplacementPrompt(count($input->garmentRefs), $prompt);
    }

    private static function visualGenerationV3Prompt(VisualGenerationInput $input): string
    {
        if (self::usesSplitLongSkirtLayout($input)) {
            return self::splitLongSkirtPrompt($input);
        }

        $context = self::garmentContext($input->garmentAttributes);
        $prompt = self::replacementV3Prompt(
            $input->scene,
            self::chineseSubjectDescription($input->subjectDescription),
            $context,
        );
        $prompt .= "\n\n".self::replacementGarmentPrompt(count($input->garmentRefs), $input->garmentAttributes, true, $context);
        $prompt = self::chineseCorePrompt($input, $context)."\n\n".$prompt;

        return $input->mode === 'separate'
            ? self::separateReplacementPrompt(count($input->garmentRefs), $prompt)
            : self::compositeReplacementPrompt(count($input->garmentRefs), $prompt);
    }

    private static function usesSplitLongSkirtLayout(VisualGenerationInput $input): bool
    {
        if ($input->scene !== 'person' || $input->mode === 'separate' || count($input->garmentAttributes) < 2) {
            return false;
        }

        $context = self::garmentContext($input->garmentAttributes);

        if (! $context['has_stockings']) {
            return false;
        }

        return self::splitLongSkirtIndex($input) !== null;
    }

    private static function splitLongSkirtIndex(VisualGenerationInput $input): ?int
    {
        foreach ($input->garmentAttributes as $index => $attributes) {
            if ((self::isSkirtAttributes($attributes) || self::isDressAttributes($attributes)) && self::isLongBottom($attributes)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private static function splitOtherGarmentIndexes(VisualGenerationInput $input, int $skirtIndex): array
    {
        $indexes = [];

        foreach (array_keys($input->garmentAttributes) as $index) {
            if ($index !== $skirtIndex) {
                $indexes[] = $index;
            }
        }

        return $indexes;
    }

    private static function splitGarmentPositionChinese(int $position, int $count): string
    {
        if ($count <= 1) {
            return '参考图 2 中唯一的衣物';
        }

        if ($count === 2) {
            return '参考图 2'.($position === 0 ? '上方' : '下方');
        }

        $row = intdiv($position, 2);
        $column = $position % 2;

        return '参考图 2'.($row === 0 ? '上方' : ($row === 1 ? '下方' : '更下方')).($column === 0 ? '左侧' : '右侧');
    }

    private static function splitLongSkirtPrompt(VisualGenerationInput $input): string
    {
        $skirtIndex = self::splitLongSkirtIndex($input);

        if ($skirtIndex === null) {
            throw new InvalidArgumentException('A long skirt or dress is required for the split layout.');
        }

        $context = self::garmentContext($input->garmentAttributes);
        $otherIndexes = self::splitOtherGarmentIndexes($input, $skirtIndex);
        $items = [];

        foreach ($input->garmentAttributes as $index => $attributes) {
            $number = $index + 1;

            $position = $index === $skirtIndex ? '参考图 3' : self::splitGarmentPositionChinese(array_search($index, $otherIndexes, true), count($otherIndexes));
            $items[] = "第 {$number} 件（{$position}）：".self::conciseGarmentDescription($attributes);
        }

        $garmentCount = count($input->garmentRefs);
        $skirtNumber = $skirtIndex + 1;
        $lines = [];
        $lines[] = "参考图 1 是唯一主体；参考图 2 包含其他选中衣物；参考图 3 单独展示第 {$skirtNumber} 件衣物：".self::conciseGarmentDescription($input->garmentAttributes[$skirtIndex]).'。';
        $lines[] = '选中衣物：'.implode('；', $items).'。';
        $lines[] = "只生成一张主体穿着这 {$garmentCount} 件衣物的写实照片。画面中只能有这一个主体，不得重复主体，也不得生成拼图、网格、白色背景、边框或单独摆放的衣物照片。";
        $lines[] = '每件衣物只能依据其对应参考图，保留自身颜色、图案、结构、长度和细节，不得在衣物之间串用属性。替换原有服装，不得保留或添加任何未选中的衣物。';
        $lines[] = '主体须从头到脚完整入镜，双脚完整可见，脚趾下方留有画面空间；不得裁掉腿部、脚踝或脚部。选中的连裤袜须作为裙子内的一件连续衣物，从腰部一直覆盖到脚趾，包括被裙子遮挡的部分；所有可见的腿部和脚部均须连续覆盖对应的丝袜。裙摆必须保持参考图中的长度，不得为展示丝袜而抬高或缩短。';

        $base = self::replacementV3Prompt($input->scene, self::chineseSubjectDescription($input->subjectDescription), $context);
        $garments = self::replacementGarmentPrompt($garmentCount, $input->garmentAttributes, true, $context);

        return implode("\n", $lines)."\n\n".$base."\n\n".$garments;
    }

    /**
     * @return list<Base64Image|ImageAttachment>
     */
    private static function splitLongSkirtAttachments(VisualGenerationInput $input): array
    {
        $skirtIndex = self::splitLongSkirtIndex($input);

        if ($skirtIndex === null) {
            throw new InvalidArgumentException('A long skirt or dress is required for the split layout.');
        }

        $otherRefs = [];

        foreach ($input->garmentRefs as $index => $ref) {
            if ($index !== $skirtIndex) {
                $otherRefs[] = $ref;
            }
        }

        return [
            self::separateImageAttachment($input->subjectImageRef),
            self::splitGarmentComposite($otherRefs),
            self::separateImageAttachment($input->garmentRefs[$skirtIndex]),
        ];
    }

    /**
     * @param  list<string>  $garmentRefs
     */
    private static function splitGarmentComposite(array $garmentRefs): Base64Image
    {
        if ($garmentRefs === []) {
            throw new InvalidArgumentException('At least one garment is required for the split layout.');
        }

        $images = array_map(function (string $ref): ImageInterface {
            $contents = Storage::disk('public')->get($ref);

            if (! is_string($contents) || $contents === '') {
                throw new InvalidArgumentException("Image reference is missing: {$ref}");
            }

            return InterventionImage::decodeBinary($contents);
        }, $garmentRefs);

        $canvasWidth = 768;
        $canvasHeight = 1024;
        $canvas = InterventionImage::createImage($canvasWidth, $canvasHeight)->fill('ffffff');
        $imageCount = count($images);
        $columns = $imageCount > 2 ? 2 : 1;
        $rows = max(1, (int) ceil($imageCount / $columns));
        $cellWidth = intdiv($canvasWidth, $columns);
        $cellHeight = intdiv($canvasHeight, $rows);

        foreach ($images as $index => $image) {
            $image->scaleDown(width: $cellWidth, height: $cellHeight);
            $column = $index % $columns;
            $row = intdiv($index, $columns);
            $x = ($column * $cellWidth) + intdiv($cellWidth - $image->width(), 2);
            $y = ($row * $cellHeight) + intdiv($cellHeight - $image->height(), 2);
            $canvas->insert($image, x: $x, y: $y);
        }

        return Base64Image::fromBase64(
            base64_encode((string) $canvas->encodeUsingFormat(Format::PNG)),
            'image/png',
        );
    }

    /**
     * @param  array{has_stockings: bool, stocking_indexes: list<int>, has_outerwear: bool, outerwear_index: int|null, has_skirt: bool, has_dress: bool, has_pants: bool, inner_index: int|null, inner_is_dress: bool, has_unknown_category: bool, skirt_indexes: list<int>, dress_indexes: list<int>}  $context
     */
    private static function chineseCorePrompt(VisualGenerationInput $input, array $context): string
    {
        $garmentCount = count($input->garmentRefs);
        $subject = $input->scene === 'mannequin' ? 'mannequin' : 'person';
        $items = [];

        foreach ($input->garmentAttributes as $index => $attributes) {
            $number = $index + 1;
            $position = self::referencePositionChinese($index, $garmentCount);
            $items[] = "第 {$number} 件（{$position}）：".self::conciseGarmentDescription($attributes);
        }

        $lines = [];
        $subjectName = $subject === 'mannequin' ? '假人' : '真人';
        $lines[] = "编辑左侧参考图中的唯一{$subjectName}。画面中只保留这一个{$subjectName}，不得重复主体，并保留主体外观、姿态、镜头角度和背景。";
        $lines[] = "将原有服装替换为右侧衣物参考网格中的 {$garmentCount} 件选中衣物：".implode('；', $items).'。';
        $lines[] = '每件衣物只能依据其对应参考图，保留自身颜色、图案、结构、长度和细节，不得在衣物之间串用属性。替换原有服装，不得保留或添加任何未选中的衣物。';
        $longSkirtIndexes = [];
        $fullLengthPantsIndexes = [];
        $shortPantsIndexes = [];

        foreach ($input->garmentAttributes as $index => $attributes) {
            if (self::isLongBottom($attributes) && (self::isSkirtAttributes($attributes) || ($attributes['category'] ?? null) === 'dresses')) {
                $longSkirtIndexes[] = $index + 1;
            }

            if (! self::isPantsAttributes($attributes)) {
                continue;
            }

            if (self::isShortPants($attributes)) {
                $shortPantsIndexes[] = $index + 1;
            } else {
                $fullLengthPantsIndexes[] = $index + 1;
            }
        }

        if ($longSkirtIndexes !== []) {
            $lines[] = self::chineseItemNumbers($longSkirtIndexes).'中的长裙或连衣裙必须保持参考图的完整长度和下摆高度；下摆应在膝盖以下并按参考图到达小腿下段，不得缩短为迷你裙或膝上裙。';
        }

        if ($fullLengthPantsIndexes !== []) {
            $lines[] = self::chineseItemNumbers($fullLengthPantsIndexes).'中的长裤必须保持参考图的完整长度、腰部、裤腿形状、裤脚高度和材质；不得缩短或裁成七分裤、短裤或其他短款裤装。';
        }

        if ($shortPantsIndexes !== []) {
            $lines[] = self::chineseItemNumbers($shortPantsIndexes).'中的短裤必须保持参考图的长度和裤脚位置，不得加长为长裤。';
        }

        if ($context['has_stockings']) {
            $numbers = self::chineseItemNumbers($context['stocking_indexes']);
            $lines[] = "{$numbers}中的丝袜必须穿在腿部，并保持参考图所示的袜口高度和覆盖范围。若为连裤袜，必须从腰部连续覆盖至脚趾；不得缩短为及膝袜、大腿袜或短袜，也不得画成裤子或鞋子。";

            $layerBottoms = array_values(array_unique([...$context['skirt_indexes'], ...$context['dress_indexes']]));

            if ($layerBottoms !== []) {
                $bottoms = self::chineseItemNumbers($layerBottoms);
                $lines[] = "选中的{$bottoms}穿在{$numbers}丝袜外面；裙摆以上的丝袜由裙装遮盖，裙摆以下可见。裙装长度和下摆须保持参考图，不得为了露出更多腿部而缩短，也不得与丝袜合并为一件衣物。";
            }
        } else {
            $lines[] = '本次未选择丝袜、连裤袜、打底裤或袜子：不得添加，并须移除原有服装中的此类衣物，包括主体原图中已有的此类衣物。';
        }

        if ($context['has_skirt'] && ! $context['has_stockings']) {
            $lines[] = '半身裙须保持参考图中的长度和廓形，不得缩短为迷你裙或短裤，也不得画成裤子。';
        }

        if ($context['has_dress'] && ! $context['has_stockings']) {
            $lines[] = '连衣裙须保持参考图中的长度和下摆位置，不得缩短。';
        }

        if ($context['has_outerwear'] && $context['outerwear_index'] !== null && $context['inner_index'] !== null) {
            $inner = $context['inner_is_dress'] ? '连衣裙' : '上衣';
            $lines[] = "第 {$context['outerwear_index']} 件外套穿在第 {$context['inner_index']} 件{$inner}外面；内搭须按参考图保持可见，外套开合状态也须与参考图一致。";
        }

        $lines[] = "只生成一张写实照片，画面中的唯一{$subjectName}仅穿着这 {$garmentCount} 件选中衣物。不得重复主体，也不得生成拼图、网格、白色背景或单独摆放的衣物照片。";

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function isLongBottom(array $attributes): bool
    {
        if (! in_array($attributes['category'] ?? null, ['bottoms', 'skirts', 'dresses'], true)) {
            return false;
        }

        $subcategory = mb_strtolower((string) ($attributes['subcategory'] ?? ''));

        return str_contains($subcategory, 'long')
            || str_contains($subcategory, 'maxi')
            || str_contains($subcategory, '长裙')
            || str_contains($subcategory, '长裤')
            || str_contains($subcategory, '长款');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function isShortPants(array $attributes): bool
    {
        if (! self::isPantsAttributes($attributes)) {
            return false;
        }

        $subcategory = mb_strtolower((string) ($attributes['subcategory'] ?? ''));

        return str_contains($subcategory, 'short')
            || str_contains($subcategory, 'capri')
            || str_contains($subcategory, 'cropped')
            || str_contains($subcategory, '短裤')
            || str_contains($subcategory, '五分裤')
            || str_contains($subcategory, '七分裤');
    }

    private static function englishReferencePosition(int $index, int $garmentCount): string
    {
        return match ($garmentCount) {
            1 => 'center of the right side',
            2 => $index === 0 ? 'top-right' : 'bottom-right',
            3 => $index === 0 ? 'top-left' : ($index === 1 ? 'top-right' : 'bottom-left'),
            4 => match ($index) {
                0 => 'top-left',
                1 => 'top-right',
                2 => 'bottom-left',
                default => 'bottom-right',
            },
            default => 'right-side reference grid',
        };
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function englishGarmentDescription(array $attributes): string
    {
        $parts = [];
        $color = is_string($attributes['color'] ?? null) ? trim($attributes['color']) : '';
        $pattern = is_string($attributes['pattern'] ?? null) ? trim($attributes['pattern']) : '';
        $subcategory = is_string($attributes['subcategory'] ?? null) ? trim($attributes['subcategory']) : '';

        if ($color !== '') {
            $label = self::englishAttributeLabel('color', $color);

            if ($label !== '') {
                $parts[] = $label;
            }
        }

        if ($pattern !== '' && ! in_array(mb_strtolower($pattern), ['solid', '纯色'], true)) {
            $label = self::englishAttributeLabel('pattern', $pattern);

            if ($label !== '') {
                $parts[] = $label;
            }
        }

        $label = $subcategory !== ''
            ? self::englishSubcategoryLabel($subcategory)
            : self::englishCategoryLabel((string) ($attributes['category'] ?? ''));

        if ($label !== '') {
            $parts[] = $label;
        }

        return $parts === [] ? 'garment' : implode(' ', $parts);
    }

    private static function englishAttributeLabel(string $field, string $value): string
    {
        $normalized = str_replace(['_', '-'], ' ', mb_strtolower(trim($value)));
        $labels = match ($field) {
            'color' => [
                'black' => 'black',
                '白色' => 'white',
                'white' => 'white',
                '灰色' => 'gray',
                'gray' => 'gray',
                'grey' => 'gray',
                '红色' => 'red',
                'red' => 'red',
                '橙色' => 'orange',
                'orange' => 'orange',
                '黄色' => 'yellow',
                'yellow' => 'yellow',
                '绿色' => 'green',
                'green' => 'green',
                '蓝色' => 'blue',
                'blue' => 'blue',
                '紫色' => 'purple',
                'purple' => 'purple',
                '粉色' => 'pink',
                'pink' => 'pink',
                '棕色' => 'brown',
                'brown' => 'brown',
                '米色' => 'beige',
                'beige' => 'beige',
                '藏蓝色' => 'navy',
                'navy' => 'navy',
                '其他' => 'other',
                'other' => 'other',
                '黑色' => 'black',
            ],
            'pattern' => [
                'striped' => 'striped',
                '条纹' => 'striped',
                'plaid' => 'plaid',
                '格纹' => 'plaid',
                'polka dot' => 'polka-dot',
                '波点' => 'polka-dot',
                'floral' => 'floral',
                '花卉' => 'floral',
                'geometric' => 'geometric',
                '几何图案' => 'geometric',
                'animal' => 'animal print',
                '动物纹' => 'animal print',
                'logo' => 'logo print',
                '标识图案' => 'logo print',
                'other' => 'other',
                '其他' => 'other',
            ],
            default => [],
        };

        return $labels[$normalized] ?? '';
    }

    private static function englishSubcategoryLabel(string $value): string
    {
        $normalized = str_replace(['_', '-'], ' ', mb_strtolower(trim($value)));
        $labels = [
            'v领套头针织毛衣' => 'V-neck knit sweater',
            '连帽卫衣' => 'hooded sweatshirt',
            '连帽外套' => 'hooded jacket',
            '长款半身裙' => 'long skirt',
            '长裙' => 'long skirt',
            '中长半身裙' => 'midi skirt',
            '半身裙' => 'skirt',
            '短裙' => 'short skirt',
            '迷你裙' => 'mini skirt',
            '连衣裙' => 'dress',
            '牛仔裤' => 'jeans',
            '长裤' => 'pants',
            '短裤' => 'shorts',
            '打底裤' => 'leggings',
            '丝袜' => 'stockings',
            '连裤袜' => 'tights',
            '裤袜' => 'tights',
            '长筒袜' => 'knee-high stockings',
        ];

        if (isset($labels[$normalized])) {
            return $labels[$normalized];
        }

        return $normalized;
    }

    private static function englishCategoryLabel(string $category): string
    {
        return match (mb_strtolower(trim($category))) {
            'tops' => 'top',
            'bottoms' => 'bottom',
            'outerwear' => 'outerwear',
            'dresses' => 'dress',
            'shoes' => 'shoes',
            'accessories' => 'accessory',
            default => 'garment',
        };
    }

    /**
     * @param  list<int>  $indexes
     */
    private static function englishItemNumbers(array $indexes): string
    {
        $indexes = array_values(array_unique($indexes));
        sort($indexes);
        $labels = array_map(static fn (int $index): string => 'item '.$index, $indexes);

        if (count($labels) === 1) {
            return $labels[0];
        }

        $last = array_pop($labels);

        return implode(', ', $labels).' and '.$last;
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
        $lines[] = '主体描述：'.self::promptDetail(
            self::chineseSubjectDescription($input->subjectDescription),
            VisualGenerationInput::MAX_SUBJECT_DESCRIPTION_LENGTH,
        ).'。';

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

    private static function replacementV2Prompt(string $scene, string $subjectDescription): string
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
     * @param  array{
     *     has_stockings: bool,
     *     stocking_indexes: list<int>,
     *     has_outerwear: bool,
     *     outerwear_index: int|null,
     *     has_skirt: bool,
     *     has_dress: bool,
     *     has_pants: bool,
     *     inner_index: int|null,
     *     inner_is_dress: bool,
     *     has_unknown_category: bool,
     *     skirt_indexes: list<int>,
     *     dress_indexes: list<int>
     * }  $context
     */
    private static function replacementV3Prompt(string $scene, string $subjectDescription, array $context): string
    {
        $sceneName = match ($scene) {
            'mannequin' => '假人',
            'person' => '真人',
            default => $scene,
        };
        $subject = '场景：'.$sceneName.'。主体描述：'.self::promptDetail(
            $subjectDescription,
            VisualGenerationInput::MAX_SUBJECT_DESCRIPTION_LENGTH,
        );

        $stockingRule = $context['has_stockings']
            ? '本次选中的丝袜必须按对应参考图穿在腿部，并保持参考图的袜口高度和覆盖范围；若参考图是连裤袜，必须从腰部连续覆盖大腿、膝盖、小腿至脚部，不得截短为膝下袜、中筒袜或短袜；不得遗漏，也不得画成下装裤子或鞋子；未选中的丝袜、连裤袜、打底裤等腿部衣物不得新增或保留。'
            : '本次未选择丝袜，不得新增或保留任何未选中的丝袜、连裤袜、长筒袜、打底裤等腿部衣物；主体原图已有的丝袜、连裤袜或打底裤也必须移除。';

        $task = $subject."\n\n".<<<'PROMPT'
            任务：换装。把主体身上的原有服装替换为全部衣物参考中的衣物，生成且仅生成一张完整穿搭图，展示主体穿着这些衣物的效果。每一件参考衣物都必须实际穿在主体身上，不能只作为风格参考，也不能保留原有服装。
            PROMPT;

        $conflict = <<<'PROMPT'
            保留主体身份、真人面部或无面部假人头部、发型（如有）、体型、姿态、镜头视角和背景；主体为假人时保持无面部。原有服装必须被完全替换：本次未选中的原有衣物（包括未选中的丝袜、连裤袜、打底裤、鞋袜及其他配饰）不得保留或复现；未被任何衣物覆盖的身体部位（如面部、头发、皮肤）及非服装背景保持主体原样，不得以“保持原样”为由保留任何未选中的衣物。忽略衣物参考图中的人物、身体、背景、白色底、网格以及非衣物的标签文字；衣物本身的印花和文字标识必须保留。
            PROMPT;
        $conflict .= ' '.$stockingRule;

        $details = <<<'PROMPT'
            每件衣物必须逐件对应：保留其结构、轮廓、覆盖范围、下摆长度、颜色、图案、材质、缝线、文字标识和可见细节，不同衣物之间的颜色、图案、文字和属性不得串用。
            PROMPT;

        if ($context['has_outerwear'] && $context['inner_index'] !== null) {
            $details .= "\n\n".'同时穿着内搭和外套时，内搭必须从外套中露出并保持可辨认；内搭的印花、文字、袖口图案只能出现在内搭上，不得复制到外套上；内搭的袖口被外套遮住时，不要为了展示图案把内搭图案移到外套上。';
        }

        $bottomRules = [];

        if ($context['has_pants']) {
            $bottomRules[] = '裤装必须保持参考图的裤腿、裤脚、版型、长度和材质；长裤从腰部连续延伸至参考图的裤脚高度（脚踝或鞋面），双腿及裤脚完整入镜，不得在小腿以上截断或改短；短裤则严格保持参考图长度，不得擅自加长；不得画成其他下装';
        }

        if ($context['has_skirt']) {
            $bottomRules[] = '半身裙必须保持参考图的腰线、裙长、裙摆位置和轮廓，不得改短为短裙、超短裙或短裤，也不得画成裤子';
        }

        if ($context['has_dress']) {
            $bottomRules[] = '连衣裙必须保持参考图的长度、裙摆位置、下摆和轮廓，不得改短为短裙或超短裙';
        }

        if ($context['has_stockings']) {
            $numbers = implode('、', array_map(fn (int $number): string => "第 {$number} 件", $context['stocking_indexes']));
            $bottomRules[] = "{$numbers}丝袜应按参考图穿在腿部，保持参考图的袜口高度和覆盖范围；若参考图是连裤袜，必须从腰部连续覆盖大腿、膝盖、小腿至脚部，不得截短为膝下袜、中筒袜或短袜；不得遗漏，也不得画成下装裤子或鞋子";
        }

        if (($context['has_skirt'] || $context['has_dress']) && $context['has_stockings']) {
            $stylingNumbers = implode('、', array_map(fn (int $number): string => "第 {$number} 件", [...$context['skirt_indexes'], ...$context['dress_indexes']]));
            $stockingNumbers = implode('、', array_map(fn (int $number): string => "第 {$number} 件", $context['stocking_indexes']));
            $bottomRules[] = "{$stylingNumbers}裙装穿在{$stockingNumbers}丝袜外面，丝袜在裙摆以上被裙装覆盖、在裙摆以下可见，两件是独立衣物，不得把裙装与丝袜合并成连裤袜、打底裤或裤子；保持参考图的裙长和丝袜袜口高度，不得为了展示丝袜而缩短裙长、抬高或降低袜口";
        }

        if ($bottomRules === [] && $context['has_unknown_category']) {
            $bottomRules[] = '下装（如适用）应从腰部连续延伸至参考图所示的下摆长度，保留裤腿、下摆或开衩等对应结构，照片裁切之外的下装面料自然延伸出画面';
        }

        if ($bottomRules !== []) {
            $details .= "\n\n".implode('；', $bottomRules).'。';

            if ($context['has_pants'] || $context['has_skirt'] || $context['has_dress']) {
                $details .= '照片裁切之外的下装面料自然延伸出画面。';
            }
        }

        $details .= "\n\n".'输出一张连续的穿搭主体图，不得使用拼图或多视角。';

        return $task."\n\n".$conflict."\n\n".$details;
    }

    /**
     * @param  list<array<string, mixed>>  $garmentAttributes
     * @return array{
     *     has_stockings: bool,
     *     stocking_indexes: list<int>,
     *     has_outerwear: bool,
     *     outerwear_index: int|null,
     *     has_skirt: bool,
     *     has_dress: bool,
     *     has_pants: bool,
     *     inner_index: int|null,
     *     inner_is_dress: bool,
     *     has_unknown_category: bool,
     *     skirt_indexes: list<int>,
     *     dress_indexes: list<int>
     * }
     */
    private static function garmentContext(array $garmentAttributes): array
    {
        $context = [
            'has_stockings' => false,
            'stocking_indexes' => [],
            'has_outerwear' => false,
            'outerwear_index' => null,
            'has_skirt' => false,
            'has_dress' => false,
            'has_pants' => false,
            'inner_index' => null,
            'inner_is_dress' => false,
            'has_unknown_category' => false,
            'skirt_indexes' => [],
            'dress_indexes' => [],
        ];
        $knownCategories = ['tops', 'bottoms', 'outerwear', 'dresses', 'shoes', 'accessories', 'other'];

        foreach ($garmentAttributes as $index => $attributes) {
            $number = $index + 1;
            $category = is_string($attributes['category'] ?? null) ? $attributes['category'] : null;

            if (self::isStockingsAttributes($attributes)) {
                $context['has_stockings'] = true;
                $context['stocking_indexes'][] = $number;
            }

            if ($category === 'outerwear') {
                $context['has_outerwear'] = true;

                if ($context['outerwear_index'] === null) {
                    $context['outerwear_index'] = $number;
                }
            }

            if (self::isSkirtAttributes($attributes)) {
                $context['has_skirt'] = true;
                $context['skirt_indexes'][] = $number;
            }

            if (self::isDressAttributes($attributes)) {
                $context['has_dress'] = true;
                $context['dress_indexes'][] = $number;
            }

            if (self::isPantsAttributes($attributes)) {
                $context['has_pants'] = true;
            }

            if (! in_array($category, $knownCategories, true)) {
                $context['has_unknown_category'] = true;
            }

            if ($context['inner_index'] === null && in_array($category, ['tops', 'dresses'], true)) {
                $context['inner_index'] = $number;
                $context['inner_is_dress'] = $category === 'dresses';
            }
        }

        return $context;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function isStockingsAttributes(array $attributes): bool
    {
        if (! in_array($attributes['category'] ?? null, ['accessories', 'bottoms'], true)) {
            return false;
        }

        $subcategory = is_string($attributes['subcategory'] ?? null) ? mb_strtolower($attributes['subcategory']) : '';

        return self::matchesSubcategory($subcategory, ['stocking', 'stockings', 'tights', 'pantyhose', 'hosiery', '丝袜', '裤袜', '长筒袜', '连裤袜', '打底袜']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function isSkirtAttributes(array $attributes): bool
    {
        if (self::isStockingsAttributes($attributes)) {
            return false;
        }

        $category = $attributes['category'] ?? null;

        if ($category === 'skirts') {
            return true;
        }

        if ($category !== 'bottoms') {
            return false;
        }

        $subcategory = is_string($attributes['subcategory'] ?? null) ? mb_strtolower($attributes['subcategory']) : '';

        return self::matchesSubcategory($subcategory, [
            'skirt',
            'skirts',
            'miniskirt',
            'midiskirt',
            'maxiskirt',
            '半身裙',
            '半裙',
            '短裙',
            '中裙',
            '长裙',
            '中长裙',
            '中长半身裙',
            '长半身裙',
            '短半身裙',
            '迷你裙',
            '百褶裙',
            'a字裙',
            '包臀裙',
            '伞裙',
            '直筒裙',
            '铅笔裙',
            '牛仔裙',
            '纱裙',
            '高腰裙',
            '开叉裙',
            '蛋糕裙',
            '鱼尾裙',
            '蓬蓬裙',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function isDressAttributes(array $attributes): bool
    {
        return ($attributes['category'] ?? null) === 'dresses';
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function isPantsAttributes(array $attributes): bool
    {
        if (($attributes['category'] ?? null) !== 'bottoms' || self::isStockingsAttributes($attributes) || self::isSkirtAttributes($attributes)) {
            return false;
        }

        $subcategory = is_string($attributes['subcategory'] ?? null) ? mb_strtolower($attributes['subcategory']) : '';

        return self::matchesSubcategory($subcategory, [
            'pant',
            'pants',
            'trouser',
            'trousers',
            'jeans',
            'shorts',
            'leggings',
            'legging',
            'slacks',
            'chinos',
            'joggers',
            'sweatpants',
            'culottes',
            '裤子',
            '长裤',
            '短裤',
            '牛仔裤',
            '阔腿裤',
            '运动裤',
            '休闲裤',
            '西裤',
            '打底裤',
            '紧身裤',
            '喇叭裤',
            '铅笔裤',
            '工装裤',
            '背带裤',
            '五分裤',
            '七分裤',
            '九分裤',
            '安全裤',
            '卫裤',
            '沙滩裤',
            '灯笼裤',
            '哈伦裤',
            '裤装',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $garmentAttributes
     */
    private static function replacementGarmentPrompt(
        int $garmentCount,
        array $garmentAttributes,
        bool $useChineseValues = false,
        ?array $context = null,
    ): string {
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
                        ? self::attributeLabel($attributes, $field, $attributes[$field])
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

            $role = $context === null
                ? self::garmentRole($attributes, $number)
                : self::garmentRoleV3($attributes, $number, $context);

            if ($role !== null) {
                $roles[] = $role;
            }
        }

        $lines[] = '未列出的属性以对应原始衣物照片为准，并依据参考图保留版型、结构、覆盖范围和可见细节。';

        if ($roles !== []) {
            $lines[] = '穿着层次：'.implode('；', $roles).'。全部 '.$garmentCount.' 件衣物同时穿上，不得遗漏，并确保每件衣物在结果中可辨认。';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function attributeLabel(array $attributes, string $field, string $value): string
    {
        $label = $attributes[$field.'_label'] ?? null;

        if (is_string($label) && trim($label) !== '') {
            return $label;
        }

        return self::chineseAttributeValue($field, $value);
    }

    private static function chineseAttributeValue(string $field, string $value): string
    {
        $normalized = preg_replace('/\s+/u', ' ', str_replace(['_', '-'], ' ', strtolower(trim($value)))) ?? '';
        $labels = match ($field) {
            'category' => [
                'tops' => '上衣',
                'bottoms' => '下装',
                'outerwear' => '外套',
                'dresses' => '连衣裙',
                'shoes' => '鞋',
                'accessories' => '配饰',
                'other' => '其他',
            ],
            'subcategory' => [
                'hoodie' => '连帽衫',
                'track jacket' => '运动外套',
                'jeans' => '牛仔裤',
                'flared jeans' => '喇叭牛仔裤',
                'coat' => '外套',
                'off shoulder blouse' => '露肩上衣',
                'blouse' => '衬衫上衣',
                'shirt' => '衬衫',
                't shirt' => 'T恤',
                'sweater' => '毛衣',
                'cardigan' => '开衫',
                'windbreaker' => '防风外套',
                'hooded windbreaker' => '连帽防风外套',
                'pants' => '裤子',
                'trousers' => '裤子',
                'shorts' => '短裤',
                'leggings' => '打底裤',
                'skirt' => '半身裙',
                'mini skirt' => '迷你半身裙',
                'midi skirt' => '中长半身裙',
                'maxi skirt' => '长半身裙',
                'dress' => '连衣裙',
                'stockings' => '丝袜',
                'tights' => '连裤袜',
                'pantyhose' => '连裤袜',
            ],
            'color', 'secondary_color' => [
                'black' => '黑色',
                'white' => '白色',
                'gray' => '灰色',
                'grey' => '灰色',
                'red' => '红色',
                'orange' => '橙色',
                'yellow' => '黄色',
                'green' => '绿色',
                'blue' => '蓝色',
                'purple' => '紫色',
                'pink' => '粉色',
                'brown' => '棕色',
                'beige' => '米色',
                'navy' => '藏蓝色',
                'other' => '其他',
            ],
            'pattern' => [
                'solid' => '纯色',
                'striped' => '条纹',
                'plaid' => '格纹',
                'polka dot' => '波点',
                'floral' => '花卉',
                'geometric' => '几何图案',
                'animal' => '动物纹',
                'logo' => '标识图案',
                'other' => '其他',
            ],
            default => [],
        };

        return $labels[$normalized] ?? (preg_match('/[a-z]/i', $value) === 1 ? '以参考图为准' : $value);
    }

    private static function referencePositionChinese(int $index, int $garmentCount): string
    {
        return match ($garmentCount) {
            1 => '右侧中央',
            2 => $index === 0 ? '右上方' : '右下方',
            3 => $index === 0 ? '左上方' : ($index === 1 ? '右上方' : '左下方'),
            4 => match ($index) {
                0 => '左上方',
                1 => '右上方',
                2 => '左下方',
                default => '右下方',
            },
            default => '右侧参考网格',
        };
    }

    /**
     * @param  list<int>  $indexes
     */
    private static function chineseItemNumbers(array $indexes): string
    {
        $indexes = array_values(array_unique($indexes));
        sort($indexes);
        $labels = array_map(static fn (int $index): string => "第 {$index} 件", $indexes);

        if (count($labels) === 1) {
            return $labels[0];
        }

        $last = array_pop($labels);

        return implode('、', $labels).'和'.$last;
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
                $label = self::attributeLabel($attributes, $field, $value);

                if ($label !== '以参考图为准' && $label !== '纯色') {
                    $parts[] = $label;
                }
            }
        }

        $subcategory = $attributes['subcategory'] ?? null;
        $hasSubcategory = false;

        if (is_string($subcategory) && trim($subcategory) !== '') {
            $label = self::attributeLabel($attributes, 'subcategory', $subcategory);

            if ($label !== '以参考图为准') {
                $parts[] = $label;
                $hasSubcategory = true;
            }
        }

        if (! $hasSubcategory) {
            $category = $attributes['category'] ?? null;

            if (is_string($category) && trim($category) !== '') {
                $label = self::attributeLabel($attributes, 'category', $category);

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
     * @param  array<string, mixed>  $attributes
     * @param  array{
     *     has_stockings: bool,
     *     stocking_indexes: list<int>,
     *     has_outerwear: bool,
     *     outerwear_index: int|null,
     *     has_skirt: bool,
     *     has_dress: bool,
     *     has_pants: bool,
     *     inner_index: int|null,
     *     inner_is_dress: bool,
     *     has_unknown_category: bool,
     *     skirt_indexes: list<int>,
     *     dress_indexes: list<int>
     * }  $context
     */
    private static function garmentRoleV3(array $attributes, int $number, array $context): ?string
    {
        $category = $attributes['category'] ?? null;

        if (self::isStockingsAttributes($attributes)) {
            return "第 {$number} 件是丝袜，穿在腿部，按参考图保持袜口高度和覆盖范围；若参考图是连裤袜，必须从腰部连续覆盖大腿、膝盖、小腿至脚部，不得截短为膝下袜、中筒袜或短袜；替换原有袜子或打底，不得遗漏，也不得画成下装裤子或鞋子";
        }

        if ($category === 'bottoms') {
            if (self::isSkirtAttributes($attributes)) {
                return "第 {$number} 件是半身裙，穿在下身，替换原有下装；保持参考图的腰线、裙长、裙摆位置和轮廓，不得改短为短裙、超短裙或短裤，也不得画成裤子";
            }

            if (self::isPantsAttributes($attributes)) {
                return "第 {$number} 件是裤子，穿在下身，替换原有下装；保持参考图的腰部、裤腿、裤脚、版型、长度和材质，不得改短或画成其他下装";
            }

            return "第 {$number} 件是下装，穿在下身，替换原有下装";
        }

        return match ($category) {
            'outerwear' => $context['inner_index'] !== null
                ? "第 {$number} 件是外套，穿在最外层上身，替换原有上身服装；覆盖在第 {$context['inner_index']} 件".($context['inner_is_dress'] ? '连衣裙' : '上衣').'外面，并保持参考图的开合状态：参考图敞开时不得拉合，要露出内搭的帽子、领口和胸前细节'
                : "第 {$number} 件是外套，穿在最外层上身，替换原有上身服装；保持参考图的开合状态：参考图敞开时不得拉合",
            'tops' => $context['has_outerwear'] && $context['outerwear_index'] !== null
                ? "第 {$number} 件是上衣，穿在上身，替换原有上身服装；穿在第 {$context['outerwear_index']} 件外套里面，露出帽子、领口、胸前图案或下摆"
                : "第 {$number} 件是上衣，穿在上身，替换原有上身服装",
            'bottoms' => "第 {$number} 件是下装，穿在下身，替换原有下装",
            'dresses' => "第 {$number} 件是连衣裙，覆盖上身至下身，替换原有上下装；保持参考图的长度、裙摆位置、下摆和轮廓，不得改短为短裙或超短裙",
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

    private static function promptDetail(string $value, int $limit = 240): string
    {
        return mb_substr(preg_replace('/\s+/u', ' ', trim($value)) ?? '', 0, $limit);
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
