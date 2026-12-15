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
        return '只分析附件中的一张人物照片。用中文描述可观察的姿态、构图、背景和当前服装，不识别具体衣物、不推断身份、不提供穿搭建议。不确定的内容使用空字符串或空数组。';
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
        ];
    }
}
