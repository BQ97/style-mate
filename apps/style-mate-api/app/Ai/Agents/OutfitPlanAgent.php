<?php

namespace App\Ai\Agents;

use App\Ai\PromptContract;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

class OutfitPlanAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /**
     * @param  array<string, array<string, mixed>>  $candidates
     * @param  array<string, mixed>  $preferences
     * @param  array<string, mixed>  $conditions
     */
    public function __construct(
        public array $candidates = [],
        public array $preferences = [],
        public array $conditions = [],
    ) {}

    /**
     * Generate a plan only from the candidate data supplied for this call.
     */
    public function instructions(): string
    {
        return PromptContract::outfitPlan($this->candidates, $this->preferences, $this->conditions);
    }

    public function requestPrompt(): string
    {
        $prompt = '请仅使用系统提示词中的候选键生成穿搭方案：'.implode('、', array_keys($this->candidates));

        if (mb_strlen($this->instructions()) + mb_strlen($prompt) > PromptContract::MAX_OUTFIT_PROMPT_LENGTH) {
            throw new \LengthException('Outfit planning input exceeds the supported prompt length.');
        }

        return $prompt;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()->max(4)->items($schema->object(fn (JsonSchema $schema): array => [
                'candidate_key' => $schema->string()->max(120)->required(),
                'position' => $schema->integer()->min(1)->max(4)->required(),
                'reason' => $schema->string()->max(500)->required(),
            ]))->required(),
            'description' => $schema->string()->max(2000)->required(),
            'summary' => $schema->string()->max(240)->required(),
        ];
    }
}
