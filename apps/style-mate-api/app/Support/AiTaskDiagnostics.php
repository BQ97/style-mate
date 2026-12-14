<?php

namespace App\Support;

use App\Models\AiTask;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AiTaskDiagnostics
{
    private const SAFE_ERROR_CODES = [
        'source_unavailable', 'invalid_model_output', 'budget_exceeded', 'stale_outfit',
        'storage_error', 'storage_changed', 'unsafe_storage', 'provider_error', 'execution_error',
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(array $filters): LengthAwarePaginator
    {
        $query = AiTask::query();

        foreach (['store_id', 'status', 'task_type', 'created_by_employee_id', 'created_by_customer_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['operation'])) {
            $query->where(function ($query) use ($filters): void {
                $query->where('operation', $filters['operation'])
                    ->orWhere('input->operation', $filters['operation']);
            });
        }

        if (isset($filters['created_from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['created_from'])->startOfDay());
        }

        if (isset($filters['created_to'])) {
            $query->where('created_at', '<', Carbon::parse($filters['created_to'])->addDay()->startOfDay());
        }

        return $query->orderByDesc('id')->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (AiTask $task): array => $this->present($task));

    }

    /**
     * @return array<string, mixed>
     */
    public function present(AiTask $task): array
    {
        $operation = $task->operation ?? $task->input['operation'] ?? null;
        $errorMessage = match ($task->error_code) {
            'source_unavailable' => '任务素材或访问权限已失效。',
            'invalid_model_output' => '模型输出无法使用。',
            'budget_exceeded' => '生成方案超出预算。',
            'stale_outfit' => '方案单品已变化。',
            'storage_error' => '生成结果保存失败。',
            'storage_changed' => '图片存储配置已变更。',
            'unsafe_storage' => '私有图片存储配置不安全。',
            'provider_error' => 'AI 服务暂时不可用。',
            'execution_error' => '任务执行失败。',
            default => $task->status === 'failed' ? '任务执行失败。' : null,
        };

        return [
            ...$task->only(['id', 'store_id', 'outfit_id', 'task_type', 'status', 'is_simulated', 'created_at', 'updated_at']),
            'error_code' => $this->safeErrorCode($task->error_code),
            'error_message' => $errorMessage,
            'operation' => in_array($operation, ['recognition', 'subject_recognition', 'plan', 'mannequin_render', 'try_on'], true) ? $operation : null,
            'creator' => $task->created_by_employee_id !== null
                ? ['type' => 'employee', 'id' => $task->created_by_employee_id]
                : ['type' => 'customer', 'id' => $task->created_by_customer_id],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentDetail(AiTask $task): array
    {
        $attempts = DB::table('ai_task_attempts')->where('ai_task_id', $task->id);

        return [
            ...$this->present($task),
            'recorded_attempt_count' => (clone $attempts)->count(),
            'attempts' => $attempts->orderByDesc('attempt_number')->limit(20)
                ->get([
                    'attempt_number', 'status', 'provider', 'model', 'started_at', 'completed_at',
                    'input_tokens', 'output_tokens', 'cost_amount', 'cost_currency', 'error_code',
                    'image_mode', 'template_version', 'inference_parameters',
                ])
                ->map(function (object $attempt): array {
                    $started = Carbon::parse($attempt->started_at);
                    $completed = $attempt->completed_at === null ? null : Carbon::parse($attempt->completed_at);

                    return [
                        'attempt_number' => $attempt->attempt_number,
                        'status' => $attempt->status,
                        'provider' => $attempt->provider,
                        'model' => $attempt->model,
                        'started_at' => $attempt->started_at,
                        'completed_at' => $attempt->completed_at,
                        'duration_seconds_approx' => $completed !== null && $completed->greaterThanOrEqualTo($started)
                            ? (int) $started->diffInSeconds($completed) : null,
                        'input_tokens' => $attempt->input_tokens,
                        'output_tokens' => $attempt->output_tokens,
                        'cost_amount' => $attempt->cost_amount,
                        'cost_currency' => $attempt->cost_currency,
                        'error_code' => $this->safeErrorCode($attempt->error_code),
                        'image_mode' => $attempt->image_mode,
                        'template_version' => $attempt->template_version,
                        'inference_parameters' => is_string($attempt->inference_parameters)
                            ? json_decode($attempt->inference_parameters, true)
                            : null,
                    ];
                })->all(),
        ];
    }

    private function safeErrorCode(?string $code): ?string
    {
        return in_array($code, self::SAFE_ERROR_CODES, true) ? $code : null;
    }
}
