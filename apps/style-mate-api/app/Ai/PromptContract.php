<?php

namespace App\Ai;

use InvalidArgumentException;

class PromptContract
{
    public const VERSION = 'ai-core-v1';

    public const MAX_OUTFIT_PROMPT_LENGTH = 24000;

    public static function recognition(string $extra = ''): string
    {
        return '识别附件中的单件衣物，只输出可观察的建议标题、候选属性和置信度，不分析人物、不推断品牌尺码价格或材质。'.trim($extra);
    }

    public static function subjectAnalysis(string $extra = ''): string
    {
        return '只分析附件中的一张真人照片，输出可观察姿态、取景、背景、当前穿着及照片外观性别候选；无法可靠判断外观性别时使用 unknown。不识别所选衣物、不生成穿搭建议。'.trim($extra);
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

        $prompt = '本次只能使用提供的候选键，不得编造候选键或数据库标识。'
            .'方案类型以条件中的方案类型为准，只能选择与本次方案类型匹配的衣物，男女皆可衣物两类方案均可使用。'
            .'上衣角色以衣物 top_role 为准：base 仅可单穿，inner 可单穿或作内搭，outer 不可单穿、只能作外套，both 可单穿、作内搭或作外套；不得根据开衫、卫衣等子类别名称自行判断层次。'
            .'一件上衣只允许三种形式：单件 base 上衣；单件可单穿的上衣；一件可作内搭的上衣＋一件可作外套且不同的衣物（内搭+外套）。'
            .'男装方案只允许以上任一上衣形式＋一条裤子。'
            .'女装分体方案允许以上任一上衣形式＋一条裤子，或＋一条半身裙，或＋一条半身裙＋一双丝袜；'
            .'女装连衣裙方案只允许连衣裙单件，或连衣裙＋丝袜。'
            .'其他组合一律不得返回，例如只有外套、两件内搭、两件外套、只有半身裙或丝袜、裤子配丝袜、连衣裙配其他下装。'
            .'半身裙必须有上衣，丝袜只能搭配半身裙或连衣裙，不能作为唯一下装，也不能搭配裤子。'
            .'最多选择 4 件衣物。各件衣物不得重复，每件只能担任一个角色，按穿着位置排序，照片数量必须与所选单品数量一致。必须遵守所有偏好和条件。使用中文说明每件单品及整体搭配，并提供一句简短列表摘要（不超过 60 个汉字），只返回结构化结果。'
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
