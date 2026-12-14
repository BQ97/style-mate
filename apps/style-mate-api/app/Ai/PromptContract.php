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

        $prompt = '本次只能使用提供的候选键，不得编造候选键或数据库标识。最多选择四件不同候选单品，并按穿着位置排序；必须遵守所有偏好和条件。使用中文说明每件单品及整体搭配，并且只返回结构化结果。'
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
