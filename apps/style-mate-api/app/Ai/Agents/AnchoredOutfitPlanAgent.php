<?php

namespace App\Ai\Agents;

use App\Ai\PromptContract;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

class AnchoredOutfitPlanAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /**
     * @param  array<string, array<string, mixed>>  $candidates
     * @param  array<string, mixed>  $preferences
     * @param  array<string, mixed>  $conditions
     */
    public function __construct(public array $candidates, public string $anchorKey, public array $preferences = [], public array $conditions = [])
    {
        if (! array_key_exists($anchorKey, $candidates)) {
            throw new \InvalidArgumentException('Anchor must be an authorized candidate.');
        }
    }

    public function instructions(): string
    {
        return PromptContract::outfitPlan($this->candidates, $this->preferences, $this->conditions)
            .'指定单品候选键为 '.$this->anchorKey.'，必须包含在结果 items 中，且只选择能与它组成合法完整方案的配套衣物。';
    }

    public function requestPrompt(): string
    {
        $prompt = '请围绕必选候选键 '.$this->anchorKey.' 生成完整搭配：'.implode('、', array_keys($this->candidates));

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
        return (new OutfitPlanAgent)->schema($schema);
    }
}
