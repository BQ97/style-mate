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
        return 'Identify the single garment in the attached image. Return category as tops, bottoms, outerwear, dresses, shoes, accessories, or other. Return seasons as spring, summer, autumn, winter. Use null for uncertain text attributes and an empty array for uncertain lists. Never infer brand, size, or price. Confidence scores are numbers between 0 and 1.';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'attributes' => $schema->object(fn (JsonSchema $schema): array => [
                'category' => $schema->string()->nullable()->required(),
                'subcategory' => $schema->string()->nullable()->required(),
                'color' => $schema->string()->nullable()->required(),
                'secondary_color' => $schema->string()->nullable()->required(),
                'pattern' => $schema->string()->nullable()->required(),
                'seasons' => $schema->array()->items($schema->string())->required(),
                'occasions' => $schema->array()->items($schema->string())->required(),
            ])->required(),
            'confidence' => $schema->object(fn (JsonSchema $schema): array => [
                'category' => $schema->number()->min(0)->max(1)->required(),
                'subcategory' => $schema->number()->min(0)->max(1)->required(),
                'color' => $schema->number()->min(0)->max(1)->required(),
                'secondary_color' => $schema->number()->min(0)->max(1)->required(),
                'pattern' => $schema->number()->min(0)->max(1)->required(),
                'seasons' => $schema->number()->min(0)->max(1)->required(),
                'occasions' => $schema->number()->min(0)->max(1)->required(),
            ])->required(),
        ];
    }
}
