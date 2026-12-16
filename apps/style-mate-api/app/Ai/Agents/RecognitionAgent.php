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
     * Describe only what can be observed in a single garment image.
     */
    public function instructions(): string
    {
        return '仅根据附件中的单件衣物进行可观察属性识别，不分析人物。类别只能返回 tops、bottoms、outerwear、dresses、shoes、accessories 或 other；季节只能返回 spring、summer、autumn、winter。'
            . '适用性别 gender 只能返回 male（男装）、female（女装）或 unisex（男女皆可）；无法从照片可靠判断时返回 null。'
            . '上身衣物 top_role 只能返回 base（仅单穿）、inner（可作内搭）、outer（可作外套）或 both（内搭、外套皆可）；非上身衣物返回 null；无法可靠判断时返回 null。'
            . '不得根据账号资料猜测性别或穿着角色。不确定的文本属性使用 null，不确定的列表使用空数组。不得推断品牌、尺码、价格或人物信息。置信度必须是 0 到 1 之间的数字。';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'attributes' => $schema->object(fn(JsonSchema $schema): array => [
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
            'confidence' => $schema->object(fn(JsonSchema $schema): array => [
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
