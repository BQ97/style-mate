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
        return 'Analyze only the single attached person photograph. Report observable pose, framing, background, and current clothing. Do not identify selected garments, infer identity, or suggest an outfit. Use empty strings or empty arrays for uncertain details.';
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
