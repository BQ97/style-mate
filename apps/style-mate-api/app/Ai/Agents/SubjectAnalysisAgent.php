<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

class SubjectAnalysisAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): string
    {
        return '只分析附件中的一张人物照片。用中文描述可观察的姿态、构图、背景和当前服装，不识别具体衣物、不推断身份、不提供穿搭建议。appearance_gender 仅表示照片中人物的外观呈现：可明确观察为男性填 male，可明确观察为女性填 female；遮挡、模糊、多人或无法可靠判断时填 unknown。不得将此字段当作本人性别身份。不确定的其他内容使用空字符串或空数组。';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'pose' => $schema->string()->max(240)->required(),
            'framing' => $schema->string()->max(240)->required(),
            'background' => $schema->string()->max(240)->required(),
            'current_clothing' => $schema->array()->max(12)->items($schema->string()->max(120))->required(),
            'appearance_gender' => $schema->string()->enum(['male', 'female', 'unknown'])->required(),
        ];
    }
}
