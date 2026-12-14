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
        'timeout', 'connection_error', 'http_error',
        'process_interrupted',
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
        [$effectiveStatus, $effectiveErrorCode] = $this->effectiveStatus($task);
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
            'process_interrupted' => '任务或模型请求异常中断。',
            default => $task->status === 'failed' ? '任务执行失败。' : null,
        };
        if ($effectiveErrorCode === 'process_interrupted') {
            $errorMessage = '任务或模型请求异常中断。';
        }

        return [
            ...$task->only(['id', 'store_id', 'outfit_id', 'task_type', 'status', 'is_simulated', 'created_at', 'updated_at']),
            'status' => $effectiveStatus,
            'error_code' => $this->safeErrorCode($effectiveErrorCode),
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
        $calls = DB::table('ai_model_calls')->where('ai_task_id', $task->id);

        return [
            ...$this->present($task),
            'business_detail' => $this->presentBusinessDetail($task),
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
                    $stale = $attempt->status === 'processing'
                        && $started->lessThan(now()->subMinutes(10));
                    $status = $stale ? 'failed' : $attempt->status;
                    $errorCode = $stale ? 'process_interrupted' : $attempt->error_code;

                    return [
                        'attempt_number' => $attempt->attempt_number,
                        'status' => $status,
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
                        'error_code' => $this->safeErrorCode($errorCode),
                        'image_mode' => $attempt->image_mode,
                        'template_version' => $attempt->template_version,
                        'inference_parameters' => is_string($attempt->inference_parameters)
                            ? json_decode($attempt->inference_parameters, true)
                            : null,
                    ];
                })->all(),
            'recorded_model_call_count' => (clone $calls)->count(),
            'model_calls' => $calls->orderBy('sent_at')->limit(100)->get([
                'ai_task_attempt_id', 'step_number', 'invocation_id', 'operation', 'status', 'provider', 'model',
                'final_prompt', 'prompt_length', 'image_references',
                'processed_image_count', 'processed_input_bytes', 'processed_dimensions',
                'input_mode', 'inference_parameters', 'proxy_used', 'sent_at', 'completed_at',
                'http_status', 'trace_id', 'response_result', 'input_tokens', 'output_tokens',
                'cost_amount', 'cost_currency', 'first_byte_ms', 'total_ms', 'connect_ms', 'tls_ms', 'error_code',
            ])->map(function (object $call) use ($task): array {
                $sent = Carbon::parse($call->sent_at);
                $completed = $call->completed_at === null ? null : Carbon::parse($call->completed_at);
                $stale = $call->status === 'processing'
                    && $sent->lessThan(now()->subMinutes(10));
                $status = $stale ? 'interrupted' : $call->status;
                $errorCode = $stale ? 'process_interrupted' : $call->error_code;

                return [
                    'ai_task_attempt_id' => $call->ai_task_attempt_id,
                    'step_number' => $call->step_number,
                    'invocation_id' => $call->invocation_id,
                    'operation' => $call->operation,
                    'status' => $status,
                    'provider' => $call->provider,
                    'model' => $call->model,
                    'final_prompt' => $call->final_prompt,
                    'prompt_length' => $call->prompt_length,
                    'image_references' => is_string($call->image_references)
                        ? json_decode($call->image_references, true) : null,
                    'processed_image_count' => $call->processed_image_count,
                    'processed_input_bytes' => $call->processed_input_bytes,
                    'processed_dimensions' => is_string($call->processed_dimensions)
                        ? json_decode($call->processed_dimensions, true) : null,
                    'input_mode' => $call->input_mode,
                    'inference_parameters' => is_string($call->inference_parameters)
                        ? json_decode($call->inference_parameters, true) : null,
                    'proxy_used' => (bool) $call->proxy_used,
                    'sent_at' => $call->sent_at,
                    'completed_at' => $call->completed_at,
                    'duration_ms' => $completed !== null && $completed->greaterThanOrEqualTo($sent)
                        ? max(0, (int) $sent->diffInMilliseconds($completed, false)) : null,
                    'http_status' => $call->http_status,
                    'trace_id' => $call->trace_id,
                    'response_result' => is_string($call->response_result)
                        ? $this->presentResponseResult($task, json_decode($call->response_result, true))
                        : null,
                    'input_tokens' => $call->input_tokens,
                    'output_tokens' => $call->output_tokens,
                    'cost_amount' => $call->cost_amount,
                    'cost_currency' => $call->cost_currency,
                    'first_byte_ms' => $call->first_byte_ms,
                    'total_ms' => $call->total_ms,
                    'connect_ms' => $call->connect_ms,
                    'tls_ms' => $call->tls_ms,
                    'error_code' => $this->safeErrorCode($errorCode),
                ];
            })->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentBusinessDetail(AiTask $task): array
    {
        if (! is_array($task->result)) {
            return [];
        }

        $operation = $task->operation ?? $task->input['operation'] ?? null;

        if (in_array($operation, ['recognition', 'subject_recognition'], true)) {
            return $operation === 'subject_recognition'
                ? [
                    'pose' => $task->result['pose'] ?? null,
                    'framing' => $task->result['framing'] ?? null,
                    'background' => $task->result['background'] ?? null,
                    'current_clothing' => $task->result['current_clothing'] ?? [],
                    'subject_image_status' => isset($task->input['image_ref']) ? 'referenced' : null,
                ]
                : [
                    'attributes' => $task->result['attributes'] ?? null,
                    'garment_image_status' => isset($task->input['image_ref']) ? 'referenced' : null,
                ];
        }

        if ($operation === 'plan') {
            return [
                'items' => $task->result['items'] ?? [],
                'description' => $task->result['description'] ?? null,
            ];
        }

        if (in_array($operation, ['mannequin_render', 'try_on'], true)) {
            return [
                'image_status' => isset($task->result['image_ref']) ? 'saved' : null,
                'image_ref' => $task->result['image_ref'] ?? null,
                'subject_image_status' => isset($task->input['subject_image_ref'], $task->input['person_image_ref'])
                    ? 'referenced'
                    : (isset($task->input['subject_image_ref']) || isset($task->input['person_image_ref']) ? 'referenced' : null),
                'garment_reference_count' => is_array($task->input['image_refs'] ?? null)
                    ? count($task->input['image_refs']) : 0,
            ];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>|null  $result
     * @return array<string, mixed>|null
     */
    private function presentResponseResult(AiTask $task, ?array $result): ?array
    {
        if ($result === null) {
            return null;
        }

        $operation = $task->operation ?? $task->input['operation'] ?? null;
        if (in_array($operation, ['mannequin_render', 'try_on'], true)) {
            return [
                'image_status' => isset($result['image_ref']) ? 'saved' : null,
                'image_ref' => $result['image_ref'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    private function effectiveStatus(AiTask $task): array
    {
        if ($task->status !== 'processing') {
            return [$task->status, $task->error_code];
        }

        $staleBefore = now()->subMinutes(10);
        $staleAttempt = DB::table('ai_task_attempts')
            ->where('ai_task_id', $task->id)
            ->where('status', 'processing')
            ->where('started_at', '<', $staleBefore)
            ->exists();
        $staleCall = DB::table('ai_model_calls')
            ->where('ai_task_id', $task->id)
            ->where('status', 'processing')
            ->where('sent_at', '<', $staleBefore)
            ->exists();

        return $staleAttempt || $staleCall
            ? ['failed', 'process_interrupted']
            : [$task->status, $task->error_code];
    }

    private function safeErrorCode(?string $code): ?string
    {
        return in_array($code, self::SAFE_ERROR_CODES, true) ? $code : null;
    }
}
