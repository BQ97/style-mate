<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

class RecognitionAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /**
     * @param  array<string, array<string, array{id: int, code: string, label: string, parent_id: int|null}>>  $options
     */
    public function __construct(public array $options = []) {}

    /**
     * Describe only what can be observed in a single garment image.
     */
    public function instructions(): string
    {
        $options = '';

        if ($this->options !== []) {
            $lines = [];

            foreach ($this->options['category'] ?? [] as $category) {
                $subcategories = [];

                foreach ($this->options['subcategory'] ?? [] as $subcategory) {
                    if ($subcategory['parent_id'] === $category['id']) {
                        $subcategories[] = $subcategory['code'].'（'.$subcategory['label'].'）';
                    }
                }

                $lines[] = '一级分类 '.$category['code'].'（'.$category['label'].'）'
                    .($subcategories === [] ? '' : '：二级分类 '.implode('、', $subcategories));
            }

            foreach (['color' => '颜色', 'pattern' => '图案', 'season' => '季节', 'occasion' => '场合'] as $type => $label) {
                $lines[] = $label.'：'.implode('、', array_map(
                    fn (array $option): string => $option['code'].'（'.$option['label'].'）',
                    $this->options[$type] ?? [],
                ));
            }

            $options = '只能从以下有效选项中选择，返回选项的 code（也可返回中文 label）：'.implode('；', $lines).'。';
        }

        return '仅根据附件中的单件衣物进行可观察属性识别，不分析人物。'.$options
            .'同时生成一个简洁的中文建议标题 suggested_title，仅描述照片中可观察的颜色、分类和外观特征，不超过 50 个字符，不得虚构品牌、尺码、价格、材质或人物信息；无法可靠概括时返回 null。'
            .'适用性别 gender 只能返回 male（男装）、female（女装）或 unisex（男女皆可）；无法从照片可靠判断时返回 null。'
            .'上身衣物 top_role 只能返回 base（仅单穿）、inner（可作内搭）、outer（可作外套）或 both（内搭、外套皆可）；非上身衣物返回 null；无法可靠判断时返回 null。'
            .'不得根据账号资料猜测性别或穿着角色。不确定的文本属性使用 null，不确定的列表使用空数组。不得推断品牌、尺码、价格、材质或人物信息。置信度必须是 0 到 1 之间的数字。';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'suggested_title' => $schema->string()->max(50)->nullable()->required(),
            'attributes' => $schema->object(fn (JsonSchema $schema): array => [
                'category' => $schema->string()->max(80)->nullable()->required(),
                'subcategory' => $schema->string()->max(120)->nullable()->required(),
                'color' => $schema->string()->max(80)->nullable()->required(),
                'secondary_color' => $schema->string()->max(80)->nullable()->required(),
                'pattern' => $schema->string()->max(80)->nullable()->required(),
                'gender' => $schema->string()->max(20)->nullable()->required(),
                'top_role' => $schema->string()->max(20)->nullable()->required(),
                'seasons' => $schema->array()->max(4)->items($schema->string()->max(20))->required(),
                'occasions' => $schema->array()->max(12)->items($schema->string()->max(40))->required(),
            ])->required(),
            'confidence' => $schema->object(fn (JsonSchema $schema): array => [
                'suggested_title' => $schema->number()->min(0)->max(1)->required(),
                'category' => $schema->number()->min(0)->max(1)->required(),
                'subcategory' => $schema->number()->min(0)->max(1)->required(),
                'color' => $schema->number()->min(0)->max(1)->required(),
                'secondary_color' => $schema->number()->min(0)->max(1)->required(),
                'pattern' => $schema->number()->min(0)->max(1)->required(),
                'gender' => $schema->number()->min(0)->max(1)->required(),
                'top_role' => $schema->number()->min(0)->max(1)->required(),
                'seasons' => $schema->number()->min(0)->max(1)->required(),
                'occasions' => $schema->number()->min(0)->max(1)->required(),
            ])->required(),
        ];
    }
}
