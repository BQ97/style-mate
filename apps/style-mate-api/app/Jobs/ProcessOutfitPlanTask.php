<?php

namespace App\Jobs;

use App\Ai\Agents\OutfitPlanAgent;
use App\Models\AiTask;
use App\Support\AiTaskAttemptRecorder;
use App\Support\CurrentStore;
use App\Support\OutfitPlanIssuer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessOutfitPlanTask implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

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

    private function process(AiTask $task, OutfitPlanIssuer $issuer, CurrentStore $currentStore): void
    {
        $task->update(['status' => 'processing', 'error_code' => null, 'error_message' => null]);
        $actor = $task->created_by_employee_id === null ? $task->createdByCustomer : $task->createdByEmployee;

        if ($actor === null || $actor->status !== 'active'
            || ($task->created_by_employee_id !== null && $currentStore->id($actor) !== $task->store_id)) {
            $task->update(['status' => 'failed', 'error_code' => 'source_unavailable', 'error_message' => '衣物来源或访问权限已失效。']);

            return;
        }

        $input = $task->input;
        $candidates = $issuer->candidates($actor, $task->store_id, $input);
        $authorizedIds = $candidates->pluck('id')->sort()->values()->all();
        $originalIds = collect($input['candidate_ids'] ?? [])->sort()->values()->all();

        if ($authorizedIds === [] || $authorizedIds !== $originalIds) {
            $task->update(['status' => 'failed', 'error_code' => 'source_unavailable', 'error_message' => '衣物来源或访问权限已失效。']);

            return;
        }

        $preferences = $task->created_by_customer_id === null ? null : $actor->stylePreference;
        $excludedColors = $input['excluded_colors'] ?? $preferences?->avoided_colors ?? [];
        $budgetMax = $input['budget_max'] ?? $preferences?->budget_max;
        $prompt = '请先查询当前任务的可用衣物，再依据查询结果生成穿搭方案。搭配条件：'.json_encode([
            '场合' => $input['occasion'],
            '风格' => $input['style'] ?? null,
            '季节' => $input['seasons'] ?? [],
            '偏好颜色' => $input['preferred_colors'] ?? $preferences?->preferred_colors ?? [],
            '排除颜色' => $excludedColors,
            '预算上限' => $budgetMax,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $response = (new OutfitPlanAgent($task->id))->prompt($prompt, timeout: 45)->toArray();
        $items = $response['items'] ?? null;

        if (! is_array($items) || count($items) < 1 || count($items) > 4 || ! is_string($response['description'] ?? null)
            || mb_strlen($response['description']) > 2000) {
            $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配结果无法使用，请重试。']);

            return;
        }

        $selectedIds = [];
        $positions = [];
        $totalPrice = 0;

        foreach ($items as $item) {
            if (! is_array($item) || ! is_int($item['garment_id'] ?? null) || ! in_array($item['garment_id'], $authorizedIds, true)
                || ! is_int($item['position'] ?? null) || $item['position'] < 1 || $item['position'] > 4
                || ! is_string($item['reason'] ?? null) || trim($item['reason']) === '' || mb_strlen($item['reason']) > 500
                || in_array($item['garment_id'], $selectedIds, true) || in_array($item['position'], $positions, true)) {
                $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配结果无法使用，请重试。']);

                return;
            }

            $selectedIds[] = $item['garment_id'];
            $positions[] = $item['position'];
            $garment = $candidates->firstWhere('id', $item['garment_id']);

            if (in_array($garment->color, $excludedColors, true)) {
                $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '搭配结果包含已排除颜色。']);

                return;
            }

            $totalPrice += (float) $garment->price;
        }

        if ($budgetMax !== null && $totalPrice > (float) $budgetMax) {
            $task->update(['status' => 'failed', 'error_code' => 'budget_exceeded', 'error_message' => '生成方案超出预算。']);

            return;
        }

        $activeActor = $actor->fresh();
        $freshIds = $activeActor === null ? [] : $issuer->candidates($activeActor, $task->store_id, $input)
            ->pluck('id')->sort()->values()->all();

        if ($activeActor === null || $activeActor->status !== 'active'
            || ($task->created_by_employee_id !== null && $currentStore->id($activeActor) !== $task->store_id)
            || $freshIds !== $originalIds) {
            $task->update(['status' => 'failed', 'error_code' => 'source_unavailable', 'error_message' => '衣物来源或访问权限已失效。']);

            return;
        }

        usort($items, fn (array $left, array $right): int => $left['position'] <=> $right['position']);
        $task->update(['status' => 'succeeded', 'result' => [
            'items' => $items,
            'description' => trim($response['description']),
        ]]);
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
