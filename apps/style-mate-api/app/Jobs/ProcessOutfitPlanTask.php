<?php

namespace App\Jobs;

use App\Ai\Agents\AnchoredOutfitPlanAgent;
use App\Ai\Agents\OutfitPlanAgent;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Support\AiTaskAttemptRecorder;
use App\Support\CurrentStore;
use App\Support\OutfitComposition;
use App\Support\OutfitPlanIssuer;
use App\Support\OutfitStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

class ProcessOutfitPlanTask implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    /**
     * Create a queued outfit-planning task processor.
     */
    public function __construct(public int $taskId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(OutfitPlanIssuer $issuer, CurrentStore $currentStore, OutfitStore $outfits): void
    {
        $task = AiTask::query()->find($this->taskId);

        if ($task === null || $task->task_type !== 'outfit' || ($task->input['operation'] ?? null) !== 'plan'
            || in_array($task->status, ['succeeded', 'failed'], true)) {
            return;
        }

        app(AiTaskAttemptRecorder::class)->record($task, fn () => $this->process($task, $issuer, $currentStore, $outfits));
    }

    private function process(AiTask $task, OutfitPlanIssuer $issuer, CurrentStore $currentStore, OutfitStore $outfits): ?AgentResponse
    {
        $task->update(['status' => 'processing', 'error_code' => null, 'error_message' => null]);
        $actor = $task->created_by_employee_id === null ? $task->createdByCustomer : $task->createdByEmployee;

        if ($actor === null || $actor->status !== 'active'
            || ($task->created_by_employee_id !== null && $currentStore->id($actor) !== $task->store_id)) {
            $task->update(['status' => 'failed', 'error_code' => 'source_unavailable', 'error_message' => '衣物来源或访问权限已失效。']);

            return null;
        }

        $input = $task->input;
        $planGender = $input['plan_gender'] ?? null;

        if (! in_array($planGender, OutfitComposition::PLAN_GENDERS, true)) {
            $task->update(['status' => 'failed', 'error_code' => 'no_valid_combination', 'error_message' => '请重新选择男装或女装方案。']);

            return null;
        }

        $candidates = $issuer->candidates($actor, $task->store_id, $input);
        $authorizedIds = $candidates->pluck('id')->sort()->values()->all();
        $originalIds = collect($input['candidate_ids'] ?? [])->sort()->values()->all();

        if ($authorizedIds === [] || $authorizedIds !== $originalIds) {
            $task->update(['status' => 'failed', 'error_code' => 'source_unavailable', 'error_message' => '衣物来源或访问权限已失效。']);

            return null;
        }

        $compositionCandidates = $candidates->map(fn ($garment): array => [
            'id' => $garment->id,
            'category' => $garment->category,
            'subcategory' => $garment->subcategory,
            'gender' => $garment->gender,
            'top_role' => $garment->top_role,
        ])->all();

        $allowUnsetAttributes = $task->created_by_employee_id !== null;

        $anchorId = $input['anchor_garment_id'] ?? null;
        $formable = $anchorId === null
            ? OutfitComposition::hasFormableCombination($compositionCandidates, $planGender, $allowUnsetAttributes)
            : OutfitComposition::hasFormableCombinationWithAnchor($compositionCandidates, $anchorId, $planGender, $allowUnsetAttributes);

        if (! $formable) {
            $task->update([
                'status' => 'failed',
                'error_code' => 'no_valid_combination',
                'error_message' => '当前可选衣物无法组成合法搭配，请补充上衣、裤装、半身裙或女装连衣裙。',
            ]);

            return null;
        }

        $preferences = $task->created_by_customer_id === null ? null : $actor->stylePreference;
        $excludedColorIds = $input['excluded_color_ids'] ?? $preferences?->avoided_color_ids ?? [];
        $budgetMax = $input['budget_max'] ?? $preferences?->budget_max;
        $taxonomy = $issuer->taxonomy;
        $labels = $taxonomy->promptLabels($task->taxonomy_version_id);
        $index = $taxonomy->optionIndex($task->taxonomy_version_id);
        $labelsById = [];
        foreach ($labels as $type => $typeLabels) {
            $labelsById[$type] = [];
            foreach ($index[$type]['ids'] as $position => $id) {
                $labelsById[$type][(int) $id] = $index[$type]['labels'][$position];
            }
        }
        $labelOf = fn (string $type, ?int $id): ?string => $id === null ? null : ($labelsById[$type][$id] ?? null);
        $candidateData = [];
        $candidateKeyToId = [];

        foreach ($candidates as $garment) {
            $candidateKey = 'candidate_'.Str::uuid()->toString();
            $candidateKeyToId[$candidateKey] = $garment->id;
            $attributes = [
                'category' => $garment->category,
                'subcategory' => $garment->subcategory,
                'gender' => $garment->gender,
                'top_role' => $garment->top_role,
            ];

            if ($allowUnsetAttributes) {
                $attributes = OutfitComposition::normalizeAttributes($attributes);
            }
            $subcategory = $attributes['subcategory'];
            $subcategoryLabel = $subcategory === null
                ? null
                : ($labels['subcategory'][$subcategory] ?? $garment->subcategory_label ?? $subcategory);
            $candidateData[$candidateKey] = [
                '标题' => $garment->title,
                '分类' => $labelOf('category', $garment->category_id) ?? $garment->category,
                '细分类' => $subcategoryLabel,
                '颜色' => $labelOf('color', $garment->color_id) ?? $garment->color,
                '图案' => $labelOf('pattern', $garment->pattern_id) ?? $garment->pattern,
                '适用性别' => OutfitComposition::GENDER_LABELS[$attributes['gender']] ?? '未知',
                '上身角色' => $attributes['top_role'] === null
                    ? '未知'
                    : (OutfitComposition::ROLE_LABELS[$attributes['top_role']] ?? '未知'),
                '季节' => array_map(fn (int $id): string => $labelOf('season', $id) ?? '', $garment->season_ids),
                '场合' => array_map(fn (int $id): string => $labelOf('occasion', $id) ?? '', $garment->occasion_ids),
                '尺码' => $garment->size,
                '价格' => $garment->price,
            ];
        }

        $preferenceLabels = fn (string $type, array $ids): array => array_values(array_filter(
            array_map(fn (int $id): ?string => $labelOf($type, $id), $ids),
            fn (?string $label): bool => $label !== null,
        ));
        $preferences = [
            '常见场合' => $preferenceLabels('occasion', $preferences?->occasion_ids ?? []),
            '风格' => $preferences?->styles ?? [],
            '偏好颜色' => $preferenceLabels('color', $input['preferred_color_ids'] ?? $preferences?->preferred_color_ids ?? []),
            '排除颜色' => $preferenceLabels('color', $excludedColorIds),
            '季节' => $preferenceLabels('season', $input['season_ids'] ?? $preferences?->season_ids ?? []),
            '预算上限' => $budgetMax,
            '尺码偏好' => $preferences?->size_preferences ?? [],
        ];
        $conditions = [
            '场合' => $labelOf('occasion', $input['occasion_id'] ?? null),
            '指定风格' => $input['style'] ?? null,
            '指定季节' => $preferenceLabels('season', $input['season_ids'] ?? []),
            '方案类型' => OutfitComposition::GENDER_LABELS[$planGender],
        ];

        try {
            $anchorKey = $anchorId === null ? null : array_search($anchorId, $candidateKeyToId, true);
            $agent = $anchorKey === null ? new OutfitPlanAgent($candidateData, $preferences, $conditions)
                : new AnchoredOutfitPlanAgent($candidateData, $anchorKey, $preferences, $conditions);
            $response = $agent->prompt($agent->requestPrompt(), timeout: 45);
        } catch (\LengthException) {
            $task->update([
                'status' => 'failed',
                'error_code' => 'candidate_set_too_large',
                'error_message' => '可选衣物数量过多，无法在当前 AI 输入限制内生成方案。',
            ]);

            return null;
        }
        $output = $response->toArray();
        $items = $output['items'] ?? null;

        if (! is_array($items) || count($items) < 1 || count($items) > 4
            || ! is_string($output['description'] ?? null) || trim($output['description']) === ''
            || mb_strlen($output['description']) > 2000 || ! is_string($output['summary'] ?? null)
            || trim($output['summary']) === '' || mb_strlen($output['summary']) > 60) {
            $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配结果无法使用，请重试。']);

            return $response;
        }

        $selectedIds = [];
        $positions = [];
        $selectedGarments = [];
        $totalPrice = 0;

        foreach ($items as $item) {
            if (! is_array($item) || array_key_exists('garment_id', $item)) {
                $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配结果无法使用，请重试。']);

                return $response;
            }

            $candidateKey = $item['candidate_key'] ?? null;
            $garmentId = is_string($candidateKey) ? ($candidateKeyToId[$candidateKey] ?? null) : null;

            if (! is_int($garmentId) || ! in_array($garmentId, $authorizedIds, true)
                || ! is_int($item['position'] ?? null) || $item['position'] < 1 || $item['position'] > 4
                || ! is_string($item['reason'] ?? null) || trim($item['reason']) === '' || mb_strlen($item['reason']) > 500
                || in_array($garmentId, $selectedIds, true) || in_array($item['position'], $positions, true)) {
                $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配结果无法使用，请重试。']);

                return $response;
            }

            $selectedIds[] = $garmentId;
            $positions[] = $item['position'];
            $garment = $candidates->firstWhere('id', $garmentId);
            $selectedGarments[] = $garment;

            if (in_array($garment->color_id, $excludedColorIds, true)) {
                $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配结果包含已排除颜色。']);

                return $response;
            }

            $totalPrice += (float) $garment->price;
        }

        if ($budgetMax !== null && $totalPrice > (float) $budgetMax) {
            $task->update(['status' => 'failed', 'error_code' => 'budget_exceeded', 'error_message' => '生成方案超出预算。']);

            return $response;
        }

        if ($anchorId !== null && ! in_array($anchorId, $selectedIds, true)) {
            $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配结果遗漏指定单品。']);

            return $response;
        }

        sort($positions);
        if ($positions !== range(1, count($items))) {
            $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配单品顺序无效。']);

            return $response;
        }

        $selectedComposition = array_map(fn ($garment): array => [
            'id' => $garment->id,
            'category' => $garment->category,
            'subcategory' => $garment->subcategory,
            'gender' => $garment->gender,
            'top_role' => $garment->top_role,
        ], $selectedGarments);

        if (! OutfitComposition::isValid($selectedComposition, $planGender, $allowUnsetAttributes)) {
            $task->update([
                'status' => 'failed',
                'error_code' => 'invalid_combination',
                'error_message' => '搭配组合不符合男装或女装方案规则，请重试。',
            ]);

            return $response;
        }

        $activeActor = $actor->fresh();
        $freshIds = $activeActor === null ? [] : $issuer->candidates($activeActor, $task->store_id, $input)
            ->pluck('id')->sort()->values()->all();

        if ($activeActor === null || $activeActor->status !== 'active'
            || ($task->created_by_employee_id !== null && $currentStore->id($activeActor) !== $task->store_id)
            || $freshIds !== $originalIds) {
            $task->update(['status' => 'failed', 'error_code' => 'source_unavailable', 'error_message' => '衣物来源或访问权限已失效。']);

            return $response;
        }

        usort($items, fn (array $left, array $right): int => $left['position'] <=> $right['position']);
        $items = array_map(function (array $item) use ($candidateKeyToId): array {
            $garmentId = $candidateKeyToId[$item['candidate_key']];
            unset($item['candidate_key']);
            $item['garment_id'] = $garmentId;

            return $item;
        }, $items);
        DB::transaction(function () use ($task, $actor, $outfits, $items, $output, $planGender, $taxonomy): void {
            $lockedTask = AiTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedTask->status, ['succeeded', 'failed'], true)) {
                return;
            }

            $outfitId = null;

            if ($actor instanceof Customer || $actor instanceof Employee) {
                $outfit = $outfits->createGenerated(
                    $actor,
                    $task->store_id,
                    array_map(fn (array $item): array => [
                        'garment_id' => $item['garment_id'],
                        'position' => $item['position'],
                        'reason' => $item['reason'],
                    ], $items),
                    trim($output['summary']),
                    trim($output['description']),
                    $planGender,
                    $task->taxonomy_version_id,
                    $taxonomy->withConditionCodes($task->input, $task->taxonomy_version_id),
                    ! empty($task->input['garment_ids']) || isset($task->input['anchor_garment_id']),
                );
                $outfitId = $outfit->id;
            }

            $lockedTask->update(['status' => 'succeeded', 'result' => [
                'outfit_id' => $outfitId,
                'summary' => trim($output['summary']),
                'items' => $items,
                'description' => trim($output['description']),
                'plan_gender' => $planGender,
            ]]);
        });

        return $response;
    }

    public function failed(?Throwable $exception): void
    {
        AiTask::query()->whereKey($this->taskId)->whereNotIn('status', ['succeeded', 'failed'])->update([
            'status' => 'failed',
            'error_code' => 'provider_error',
            'error_message' => '穿搭方案服务暂时不可用，请稍后重试。',
        ]);
    }
}
