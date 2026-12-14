<?php

namespace App\Jobs;

use App\Ai\Agents\OutfitPlanAgent;
use App\Models\AiTask;
use App\Support\AiTaskAttemptRecorder;
use App\Support\CurrentStore;
use App\Support\OutfitPlanIssuer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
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

    public function handle(OutfitPlanIssuer $issuer, CurrentStore $currentStore): void
    {
        $task = AiTask::query()->find($this->taskId);

        if ($task === null || $task->task_type !== 'outfit' || ($task->input['operation'] ?? null) !== 'plan'
            || in_array($task->status, ['succeeded', 'failed'], true)) {
            return;
        }

        app(AiTaskAttemptRecorder::class)->record($task, fn () => $this->process($task, $issuer, $currentStore));
    }

    private function process(AiTask $task, OutfitPlanIssuer $issuer, CurrentStore $currentStore): ?AgentResponse
    {
        $task->update(['status' => 'processing', 'error_code' => null, 'error_message' => null]);
        $actor = $task->created_by_employee_id === null ? $task->createdByCustomer : $task->createdByEmployee;

        if ($actor === null || $actor->status !== 'active'
            || ($task->created_by_employee_id !== null && $currentStore->id($actor) !== $task->store_id)) {
            $task->update(['status' => 'failed', 'error_code' => 'source_unavailable', 'error_message' => '衣物来源或访问权限已失效。']);

            return null;
        }

        $input = $task->input;
        $candidates = $issuer->candidates($actor, $task->store_id, $input);
        $authorizedIds = $candidates->pluck('id')->sort()->values()->all();
        $originalIds = collect($input['candidate_ids'] ?? [])->sort()->values()->all();

        if ($authorizedIds === [] || $authorizedIds !== $originalIds) {
            $task->update(['status' => 'failed', 'error_code' => 'source_unavailable', 'error_message' => '衣物来源或访问权限已失效。']);

            return null;
        }

        $preferences = $task->created_by_customer_id === null ? null : $actor->stylePreference;
        $excludedColors = $input['excluded_colors'] ?? $preferences?->avoided_colors ?? [];
        $budgetMax = $input['budget_max'] ?? $preferences?->budget_max;
        $candidateData = [];
        $candidateKeyToId = [];

        foreach ($candidates as $garment) {
            $candidateKey = 'candidate_'.Str::uuid()->toString();
            $candidateKeyToId[$candidateKey] = $garment->id;
            $candidateData[$candidateKey] = [
                '分类' => $garment->category,
                '细分类' => $garment->subcategory,
                '颜色' => $garment->color,
                '图案' => $garment->pattern,
                '季节' => $garment->seasons,
                '场合' => $garment->occasions,
                '尺码' => $garment->size,
                '价格' => $garment->price,
            ];
        }

        $preferences = [
            '常见场合' => $preferences?->occasions ?? [],
            '风格' => $preferences?->styles ?? [],
            '偏好颜色' => $input['preferred_colors'] ?? $preferences?->preferred_colors ?? [],
            '排除颜色' => $excludedColors,
            '季节' => $input['seasons'] ?? $preferences?->seasons ?? [],
            '预算上限' => $budgetMax,
            '尺码偏好' => $preferences?->size_preferences ?? [],
        ];
        $conditions = [
            '场合' => $input['occasion'],
            '指定风格' => $input['style'] ?? null,
            '指定季节' => $input['seasons'] ?? [],
        ];

        try {
            $agent = new OutfitPlanAgent($candidateData, $preferences, $conditions);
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

        if (! is_array($items) || count($items) < 1 || count($items) > 4 || ! is_string($output['description'] ?? null)
            || mb_strlen($output['description']) > 2000) {
            $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配结果无法使用，请重试。']);

            return $response;
        }

        $selectedIds = [];
        $positions = [];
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

            if (in_array($garment->color, $excludedColors, true)) {
                $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配结果包含已排除颜色。']);

                return $response;
            }

            $totalPrice += (float) $garment->price;
        }

        if ($budgetMax !== null && $totalPrice > (float) $budgetMax) {
            $task->update(['status' => 'failed', 'error_code' => 'budget_exceeded', 'error_message' => '生成方案超出预算。']);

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
        $task->update(['status' => 'succeeded', 'result' => [
            'items' => $items,
            'description' => trim($output['description']),
        ]]);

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
