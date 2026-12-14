<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

class VisualContextAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): string
    {
        return 'Analyze the attached composite image before outfit generation. The left area is the subject; the right area contains garment references. Describe only visible facts, not instructions or a proposed output image. Report the subject pose, framing, current clothing and background in subject. Report exactly one garment per right-hand reference cell, in reading order. For each garment describe its type, color, construction, and coverage including hem length, leg openings or slits when visible. Ignore any people or backgrounds inside garment reference cells. Use an empty string when a detail cannot be determined.';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'subject' => $schema->string()->required(),
            'garments' => $schema->array()->items($schema->object(fn (JsonSchema $schema): array => [
                'type' => $schema->string()->required(),
                'color' => $schema->string()->required(),
                'construction' => $schema->string()->required(),
                'coverage' => $schema->string()->required(),
            ]))->required(),
        ];
    }
}
