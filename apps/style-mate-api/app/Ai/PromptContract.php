<?php

namespace App\Ai;

use InvalidArgumentException;

class PromptContract
{
    public const VERSION = 'ai-core-v1';

    public const MAX_OUTFIT_PROMPT_LENGTH = 24000;

    public static function recognition(string $extra = ''): string
    {
        return '识别附件中的单件衣物，只输出可观察候选属性和置信度，不分析人物、不推断品牌尺码价格。'.trim($extra);
    }

    public static function subjectAnalysis(string $extra = ''): string
    {
        return '只分析附件中的一张真人照片，输出可观察姿态、取景、背景和当前穿着，不识别所选衣物、不生成穿搭建议。'.trim($extra);
    }

    /**
     * @param  array<string, array<string, mixed>>  $candidates
     * @param  array<string, mixed>  $preferences
     * @param  array<string, mixed>  $conditions
     */
    public static function outfitPlan(array $candidates, array $preferences = [], array $conditions = []): string
    {
        if ($candidates === []) {
            throw new InvalidArgumentException('At least one authorized candidate is required.');
        }

        $prompt = 'Only use candidate keys supplied in this invocation. Never invent candidate keys or database identifiers. Select at most four different candidates, order them by wearing position, and obey all supplied style preferences and conditions. Explain each item and the overall look in Chinese. Return only the structured result.'
            ."\n\n请只依据本次候选键生成穿搭方案，不得编造候选键。"
            .json_encode([
                '候选' => $candidates,
                '偏好' => $preferences,
                '条件' => $conditions,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        if (mb_strlen($prompt) > self::MAX_OUTFIT_PROMPT_LENGTH) {
            throw new \LengthException('Outfit planning input exceeds the supported prompt length.');
        }

        return $prompt;
    }
}
