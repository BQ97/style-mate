<?php

namespace App\Support;

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Store;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

        foreach (['store_id', 'task_type', 'created_by_employee_id', 'created_by_customer_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $statusFilter = isset($filters['status']) ? (string) $filters['status'] : null;
        if (in_array($statusFilter, ['pending', 'succeeded'], true)) {
            $query->where('status', $statusFilter);
        } elseif ($statusFilter === 'processing') {
            $staleBefore = now()->subMinutes(10);
            $query->where('status', 'processing')
                ->whereNotExists(function ($subquery) use ($staleBefore): void {
                    $subquery->selectRaw('1')->from('ai_task_attempts as stale_attempt')
                        ->whereColumn('stale_attempt.ai_task_id', 'ai_tasks.id')
                        ->where('stale_attempt.status', 'processing')
                        ->where('stale_attempt.started_at', '<', $staleBefore)
                        ->whereNotExists(function ($newer): void {
                            $newer->selectRaw('1')->from('ai_task_attempts as newer_attempt')
                                ->whereColumn('newer_attempt.ai_task_id', 'stale_attempt.ai_task_id')
                                ->where(function ($where): void {
                                    $where->whereColumn('newer_attempt.attempt_number', '>', 'stale_attempt.attempt_number')
                                        ->orWhere(function ($where): void {
                                            $where->whereColumn('newer_attempt.attempt_number', '=', 'stale_attempt.attempt_number')
                                                ->whereColumn('newer_attempt.id', '>', 'stale_attempt.id');
                                        });
                                });
                        });
                })
                ->whereNotExists(function ($subquery) use ($staleBefore): void {
                    $subquery->selectRaw('1')->from('ai_model_calls as stale_call')
                        ->whereColumn('stale_call.ai_task_id', 'ai_tasks.id')
                        ->where('stale_call.status', 'processing')
                        ->where('stale_call.sent_at', '<', $staleBefore)
                        ->whereExists(function ($attempt): void {
                            $attempt->selectRaw('1')->from('ai_task_attempts as call_attempt')
                                ->whereColumn('call_attempt.id', 'stale_call.ai_task_attempt_id')
                                ->whereNotExists(function ($newer): void {
                                    $newer->selectRaw('1')->from('ai_task_attempts as newer_attempt')
                                        ->whereColumn('newer_attempt.ai_task_id', 'call_attempt.ai_task_id')
                                        ->where(function ($where): void {
                                            $where->whereColumn('newer_attempt.attempt_number', '>', 'call_attempt.attempt_number')
                                                ->orWhere(function ($where): void {
                                                    $where->whereColumn('newer_attempt.attempt_number', '=', 'call_attempt.attempt_number')
                                                        ->whereColumn('newer_attempt.id', '>', 'call_attempt.id');
                                                });
                                        });
                                });
                        })
                        ->whereNotExists(function ($newer): void {
                            $newer->selectRaw('1')->from('ai_model_calls as newer_call')
                                ->whereColumn('newer_call.ai_task_id', 'stale_call.ai_task_id')
                                ->where(function ($where): void {
                                    $where->whereColumn('newer_call.sent_at', '>', 'stale_call.sent_at')
                                        ->orWhere(function ($where): void {
                                            $where->whereColumn('newer_call.sent_at', '=', 'stale_call.sent_at')
                                                ->whereColumn('newer_call.id', '>', 'stale_call.id');
                                        });
                                });
                        });
                });
        } elseif ($statusFilter === 'failed') {
            $staleBefore = now()->subMinutes(10);
            $query->where(function ($query) use ($staleBefore): void {
                $query->where('status', 'failed')
                    ->orWhere(function ($query) use ($staleBefore): void {
                        $query->where('status', 'processing')
                            ->where(function ($query) use ($staleBefore): void {
                                $query->whereExists(function ($subquery) use ($staleBefore): void {
                                    $subquery->selectRaw('1')->from('ai_task_attempts as stale_attempt')
                                        ->whereColumn('stale_attempt.ai_task_id', 'ai_tasks.id')
                                        ->where('stale_attempt.status', 'processing')
                                        ->where('stale_attempt.started_at', '<', $staleBefore)
                                        ->whereNotExists(function ($newer): void {
                                            $newer->selectRaw('1')->from('ai_task_attempts as newer_attempt')
                                                ->whereColumn('newer_attempt.ai_task_id', 'stale_attempt.ai_task_id')
                                                ->where(function ($where): void {
                                                    $where->whereColumn('newer_attempt.attempt_number', '>', 'stale_attempt.attempt_number')
                                                        ->orWhere(function ($where): void {
                                                            $where->whereColumn('newer_attempt.attempt_number', '=', 'stale_attempt.attempt_number')
                                                                ->whereColumn('newer_attempt.id', '>', 'stale_attempt.id');
                                                        });
                                                });
                                        });
                                })->orWhereExists(function ($subquery) use ($staleBefore): void {
                                    $subquery->selectRaw('1')->from('ai_model_calls as stale_call')
                                        ->whereColumn('stale_call.ai_task_id', 'ai_tasks.id')
                                        ->where('stale_call.status', 'processing')
                                        ->where('stale_call.sent_at', '<', $staleBefore)
                                        ->whereExists(function ($attempt): void {
                                            $attempt->selectRaw('1')->from('ai_task_attempts as call_attempt')
                                                ->whereColumn('call_attempt.id', 'stale_call.ai_task_attempt_id')
                                                ->whereNotExists(function ($newer): void {
                                                    $newer->selectRaw('1')->from('ai_task_attempts as newer_attempt')
                                                        ->whereColumn('newer_attempt.ai_task_id', 'call_attempt.ai_task_id')
                                                        ->where(function ($where): void {
                                                            $where->whereColumn('newer_attempt.attempt_number', '>', 'call_attempt.attempt_number')
                                                                ->orWhere(function ($where): void {
                                                                    $where->whereColumn('newer_attempt.attempt_number', '=', 'call_attempt.attempt_number')
                                                                        ->whereColumn('newer_attempt.id', '>', 'call_attempt.id');
                                                                });
                                                        });
                                                });
                                        })
                                        ->whereNotExists(function ($newer): void {
                                            $newer->selectRaw('1')->from('ai_model_calls as newer_call')
                                                ->whereColumn('newer_call.ai_task_id', 'stale_call.ai_task_id')
                                                ->where(function ($where): void {
                                                    $where->whereColumn('newer_call.sent_at', '>', 'stale_call.sent_at')
                                                        ->orWhere(function ($where): void {
                                                            $where->whereColumn('newer_call.sent_at', '=', 'stale_call.sent_at')
                                                                ->whereColumn('newer_call.id', '>', 'stale_call.id');
                                                        });
                                                });
                                        });
                                });
                            });
                    });
            });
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

        $query->orderByDesc('id');
        $perPage = (int) $filters['per_page'];
        $currentPage = (int) ($filters['current_page'] ?? 1);

        $paginator = $query->paginate(perPage: $perPage, page: $currentPage);
        $tasks = $paginator->getCollection();
        $employeeIds = $tasks->pluck('created_by_employee_id')->filter()->unique()->values()->all();
        $customerIds = $tasks->pluck('created_by_customer_id')->filter()->unique()->values()->all();
        $storeIds = $tasks->pluck('store_id')->filter()->unique()->values()->all();
        $taskIds = $tasks->pluck('id')->all();
        $taxonomyLabels = $this->taxonomyLabels();
        $staleTaskIds = $this->staleTaskIds($taskIds);
        $garmentIds = [];
        foreach ($tasks as $task) {
            $items = is_array($task->result['items'] ?? null) ? $task->result['items'] : [];
            foreach ($items as $item) {
                if (is_array($item) && isset($item['garment_id'])) {
                    $garmentIds[] = (int) $item['garment_id'];
                }
            }
        }

        $context = [
            'employees' => Employee::query()->whereKey($employeeIds)->pluck('name', 'id')->all(),
            'customers' => Customer::query()->whereKey($customerIds)->pluck('name', 'id')->all(),
            'stores' => Store::query()->whereKey($storeIds)->pluck('name', 'id')->all(),
            'garments' => Garment::query()->whereKey(array_values(array_unique($garmentIds)))
                ->get(['id', 'image_ref', 'category', 'subcategory', 'color', 'secondary_color', 'pattern', 'seasons', 'occasions'])->keyBy('id')->all(),
            'taxonomy_labels' => $taxonomyLabels,
            'calls' => $this->summarizeModelCalls($taskIds),
            'stale_task_ids' => $staleTaskIds,
        ];

        return $paginator->through(fn (AiTask $task): array => $this->present($task, $context));

    }

    /**
     * @return array<string, mixed>
     */
    public function present(AiTask $task, array $context = []): array
    {
        $operation = $task->operation ?? $task->input['operation'] ?? null;
        [$effectiveStatus, $effectiveErrorCode] = $this->effectiveStatus($task, $context);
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

        $employeeId = $task->created_by_employee_id;
        $customerId = $task->created_by_customer_id;
        $creatorName = $employeeId !== null
            ? ($context['employees'][$employeeId] ?? null)
            : ($context['customers'][$customerId] ?? null);
        $storeName = $task->store_id === null ? null : ($context['stores'][$task->store_id] ?? null);
        $summary = $context['calls'][$task->id] ?? [
            'input_tokens' => null,
            'output_tokens' => null,
            'first_byte_ms' => null,
            'total_ms' => null,
            'output_tps' => null,
        ];

        return [
            ...$task->only(['id', 'store_id', 'outfit_id', 'task_type', 'status', 'is_simulated', 'created_at', 'updated_at']),
            'status' => $effectiveStatus,
            'created_at' => $task->created_at?->toIso8601String(),
            'updated_at' => $task->updated_at?->toIso8601String(),
            'error_code' => $this->safeErrorCode($effectiveErrorCode),
            'error_message' => $errorMessage,
            'operation' => in_array($operation, ['recognition', 'subject_recognition', 'plan', 'mannequin_render', 'try_on'], true) ? $operation : null,
            'creator' => $task->created_by_employee_id !== null
                ? ['type' => 'employee', 'id' => $task->created_by_employee_id]
                : ['type' => 'customer', 'id' => $task->created_by_customer_id],
            'creator_name' => is_string($creatorName) && trim($creatorName) !== '' ? $creatorName : null,
            'store_name' => is_string($storeName) && trim($storeName) !== '' ? $storeName : null,
            ...$summary,
            'image_summary' => $this->presentImageSummary($task, $context),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentDetail(AiTask $task): array
    {
        $attempts = DB::table('ai_task_attempts')->where('ai_task_id', $task->id);
        $calls = DB::table('ai_model_calls')->where('ai_task_id', $task->id);
        $succeededVisualCallCount = (clone $calls)
            ->where('status', 'succeeded')
            ->whereIn('operation', ['mannequin_render', 'try_on'])
            ->count();
        $planItems = is_array($task->result['items'] ?? null) ? $task->result['items'] : [];
        $garmentIds = array_values(array_filter(array_map(
            fn (mixed $item): mixed => is_array($item) ? ($item['garment_id'] ?? null) : null,
            $planItems,
        ), fn (mixed $id): bool => is_int($id) || is_string($id)));
        $context = [
            'employees' => $task->created_by_employee_id === null ? [] : Employee::query()
                ->whereKey($task->created_by_employee_id)->pluck('name', 'id')->all(),
            'customers' => $task->created_by_customer_id === null ? [] : Customer::query()
                ->whereKey($task->created_by_customer_id)->pluck('name', 'id')->all(),
            'stores' => $task->store_id === null ? [] : Store::query()
                ->whereKey($task->store_id)->pluck('name', 'id')->all(),
            'garments' => Garment::query()->whereKey($garmentIds)
                ->get(['id', 'image_ref', 'category', 'subcategory', 'color', 'secondary_color', 'pattern', 'seasons', 'occasions'])->keyBy('id')->all(),
            'taxonomy_labels' => $this->taxonomyLabels(),
            'calls' => $this->summarizeModelCalls([$task->id]),
            'stale_task_ids' => $this->staleTaskIds([$task->id]),
        ];

        return [
            ...$this->present($task, $context),
            'business_detail' => $this->presentBusinessDetail($task, $context),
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
                'processed_attachment_references', 'processed_attachment_status',
                'input_mode', 'inference_parameters', 'proxy_used', 'sent_at', 'completed_at',
                'http_status', 'trace_id', 'response_result', 'input_tokens', 'output_tokens',
                'cost_amount', 'cost_currency', 'first_byte_ms', 'total_ms', 'connect_ms', 'tls_ms', 'error_code',
            ])->map(function (object $call) use ($task, $succeededVisualCallCount): array {
                $sent = Carbon::parse($call->sent_at);
                $completed = $call->completed_at === null ? null : Carbon::parse($call->completed_at);
                $stale = $call->status === 'processing'
                    && $sent->lessThan(now()->subMinutes(10));
                $status = $stale ? 'interrupted' : $call->status;
                $errorCode = $stale ? 'process_interrupted' : $call->error_code;
                $responseResult = is_string($call->response_result)
                    ? $this->presentResponseResult($task, json_decode($call->response_result, true), $status)
                    : null;
                if (
                    $status === 'succeeded'
                    && $succeededVisualCallCount === 1
                    && in_array($call->operation, ['mannequin_render', 'try_on'], true)
                    && $responseResult === null
                    && is_string($task->result['image_ref'] ?? null)
                ) {
                    $outputRef = $task->result['image_ref'];
                    $responseResult = [
                        'image_status' => 'saved',
                        'image_ref' => $outputRef,
                        'output_image_ref' => $outputRef,
                        'output_image_url' => $this->imageUrl($outputRef),
                    ];
                }
                if (
                    $status === 'succeeded'
                    && $succeededVisualCallCount === 1
                    && in_array($call->operation, ['mannequin_render', 'try_on'], true)
                    && is_array($responseResult)
                    && ($responseResult['output_image_ref'] ?? null) === null
                    && is_string($task->result['image_ref'] ?? null)
                ) {
                    $outputRef = $task->result['image_ref'];
                    $responseResult['image_status'] = 'saved';
                    $responseResult['image_ref'] = $outputRef;
                    $responseResult['output_image_ref'] = $outputRef;
                    $responseResult['output_image_url'] = $this->imageUrl($outputRef);
                }
                $imageReferences = is_string($call->image_references)
                    ? json_decode($call->image_references, true)
                    : null;
                $imageReferences = is_array($imageReferences)
                    ? array_values(array_filter($imageReferences, fn (mixed $ref): bool => is_string($ref)))
                    : null;
                if ($imageReferences !== null && in_array($call->operation, ['mannequin_render', 'try_on'], true)) {
                    $subjectRef = $task->input['subject_image_ref'] ?? $task->input['person_image_ref'] ?? null;
                    $subjectIndex = is_string($subjectRef) ? array_search($subjectRef, $imageReferences, true) : false;

                    if ($subjectIndex !== false && $subjectIndex > 0) {
                        unset($imageReferences[$subjectIndex]);
                        array_unshift($imageReferences, $subjectRef);
                        $imageReferences = array_values($imageReferences);
                    }
                }
                $imageUrls = $imageReferences === null ? null : array_values(array_filter(
                    array_map(fn (string $ref): ?string => $this->imageUrl($ref), $imageReferences),
                ));
                $processedAttachmentReferences = is_string($call->processed_attachment_references)
                    ? json_decode($call->processed_attachment_references, true)
                    : null;
                $processedAttachmentReferences = is_array($processedAttachmentReferences)
                    ? array_values(array_filter($processedAttachmentReferences, fn (mixed $ref): bool => is_string($ref)))
                    : null;
                $storedAttachmentStatus = is_string($call->processed_attachment_status)
                    ? $call->processed_attachment_status
                    : null;
                if ($storedAttachmentStatus === 'available' && $processedAttachmentReferences !== null) {
                    $existingAttachmentReferences = array_values(array_filter(
                        $processedAttachmentReferences,
                        fn (string $ref): bool => Storage::disk('public')->exists($ref),
                    ));
                    if (count($existingAttachmentReferences) !== count($processedAttachmentReferences)) {
                        $processedAttachmentReferences = null;
                        $processedAttachmentStatus = 'file_missing';
                    } else {
                        $processedAttachmentStatus = 'available';
                    }
                } elseif ($storedAttachmentStatus === 'available') {
                    $processedAttachmentReferences = null;
                    $processedAttachmentStatus = 'file_missing';
                } elseif ($storedAttachmentStatus === 'write_failed') {
                    $processedAttachmentReferences = null;
                    $processedAttachmentStatus = 'write_failed';
                } elseif ($storedAttachmentStatus === 'not_applicable') {
                    $processedAttachmentReferences = null;
                    $processedAttachmentStatus = 'not_applicable';
                } elseif ($storedAttachmentStatus === 'pending') {
                    $processedAttachmentReferences = null;
                    $processedAttachmentStatus = 'pending';
                } elseif ($processedAttachmentReferences !== null) {
                    $processedAttachmentReferences = null;
                    $processedAttachmentStatus = 'file_missing';
                } else {
                    $processedAttachmentStatus = match ($call->input_mode) {
                        'composite' => 'composite_preview_unavailable',
                        'separate' => 'separate_preview_unavailable',
                        default => null,
                    };
                }
                $processedAttachmentUrls = $processedAttachmentReferences === null ? null : array_values(array_filter(
                    array_map(fn (string $ref): ?string => $this->imageUrl($ref), $processedAttachmentReferences),
                ));
                $totalMs = $call->total_ms === null ? null : (int) $call->total_ms;
                $outputTokens = $call->output_tokens === null ? null : (int) $call->output_tokens;
                $outputTps = $outputTokens !== null && $totalMs !== null && $totalMs > 0
                    ? round($outputTokens / ($totalMs / 1000), 3)
                    : null;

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
                    'image_references' => $imageReferences,
                    'image_urls' => $imageUrls,
                    'processed_image_count' => $call->processed_image_count,
                    'processed_input_bytes' => $call->processed_input_bytes,
                    'processed_dimensions' => is_string($call->processed_dimensions)
                        ? json_decode($call->processed_dimensions, true) : null,
                    'processed_attachment_references' => $processedAttachmentReferences,
                    'processed_attachment_urls' => $processedAttachmentUrls,
                    'processed_attachment_status' => $processedAttachmentStatus,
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
                    'response_result' => $responseResult,
                    'result' => $responseResult,
                    'input_tokens' => $call->input_tokens,
                    'output_tokens' => $call->output_tokens,
                    'cost_amount' => $call->cost_amount,
                    'cost_currency' => $call->cost_currency,
                    'first_byte_ms' => $call->first_byte_ms,
                    'total_ms' => $call->total_ms,
                    'output_tps' => $outputTps,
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
    private function presentBusinessDetail(AiTask $task, array $context = []): array
    {
        if (! is_array($task->result)) {
            $taskResult = [];
        } else {
            $taskResult = $task->result;
        }

        $operation = $task->operation ?? $task->input['operation'] ?? null;

        if (in_array($operation, ['recognition', 'subject_recognition'], true)) {
            $inputRef = is_string($task->input['image_ref'] ?? null) ? $task->input['image_ref'] : null;
            $inputUrl = $inputRef === null ? null : $this->imageUrl($inputRef);

            return $operation === 'subject_recognition'
                ? [
                    'subject_image_ref' => $inputRef,
                    'subject_image_url' => $inputUrl,
                    'input_image_ref' => $inputRef,
                    'input_image_url' => $inputUrl,
                    'pose' => $taskResult['pose'] ?? null,
                    'framing' => $taskResult['framing'] ?? null,
                    'background' => $taskResult['background'] ?? null,
                    'current_clothing' => $taskResult['current_clothing'] ?? [],
                    'appearance_gender' => $taskResult['appearance_gender'] ?? null,
                    'subject_image_status' => $inputRef !== null ? 'referenced' : null,
                ]
                : [
                    'garment_image_ref' => $inputRef,
                    'garment_image_url' => $inputUrl,
                    'input_image_ref' => $inputRef,
                    'input_image_url' => $inputUrl,
                    'attributes' => $this->presentAttributes(
                        is_array($taskResult['attributes'] ?? null) ? $taskResult['attributes'] : null,
                        $context['taxonomy_labels'] ?? [],
                    ),
                    'garment_image_status' => $inputRef !== null ? 'referenced' : null,
                ];
        }

        if ($operation === 'plan') {
            $items = is_array($taskResult['items'] ?? null) ? $taskResult['items'] : [];
            $garmentIds = array_values(array_filter(array_map(
                fn (array $item): mixed => $item['garment_id'] ?? null,
                array_filter($items, fn (mixed $item): bool => is_array($item)),
            ), fn (mixed $id): bool => is_int($id) || is_string($id)));
            $garments = Garment::query()->whereKey($garmentIds)
                ->get(['id', 'image_ref', 'category', 'subcategory', 'color', 'secondary_color', 'pattern', 'seasons', 'occasions'])
                ->keyBy('id');
            $taxonomyLabels = $context['taxonomy_labels'] ?? [];
            $normalizedItems = array_map(function (array $item) use ($garments, $taxonomyLabels): array {
                $garmentId = isset($item['garment_id']) ? (int) $item['garment_id'] : null;
                $garment = $garmentId === null ? null : $garments->get($garmentId);
                $garmentRef = is_string($garment?->image_ref) ? $garment->image_ref : null;
                $fallbackRef = is_string($item['image_ref'] ?? null) ? $item['image_ref'] : null;
                $ref = $garmentRef ?? $fallbackRef;
                $garmentAttributes = $garment === null ? null : $this->presentAttributes([
                    'category' => $garment->category,
                    'subcategory' => $garment->subcategory,
                    'color' => $garment->color,
                    'secondary_color' => $garment->secondary_color,
                    'pattern' => $garment->pattern,
                    'seasons' => $garment->seasons,
                    'occasions' => $garment->occasions,
                ], $taxonomyLabels);

                return [
                    ...$item,
                    'garment_image_ref' => $ref,
                    'garment_image_url' => $ref === null ? null : $this->imageUrl($ref),
                    'garment_attributes' => $garmentAttributes,
                ];
            }, array_filter($items, fn (mixed $item): bool => is_array($item)));

            return [
                'items' => array_values($normalizedItems),
                'description' => $taskResult['description'] ?? null,
            ];
        }

        if (in_array($operation, ['mannequin_render', 'try_on'], true)) {
            $subjectRef = is_string($task->input['subject_image_ref'] ?? null)
                ? $task->input['subject_image_ref']
                : (is_string($task->input['person_image_ref'] ?? null) ? $task->input['person_image_ref'] : null);
            $garmentRefs = is_array($task->input['image_refs'] ?? null)
                ? array_values(array_filter($task->input['image_refs'], fn (mixed $ref): bool => is_string($ref)))
                : [];
            $subjectUrls = $subjectRef === null ? [] : array_values(array_filter([$this->imageUrl($subjectRef)]));
            $garmentUrls = array_values(array_filter(array_map(fn (string $ref): ?string => $this->imageUrl($ref), $garmentRefs)));
            $outputRef = is_string($taskResult['image_ref'] ?? null) ? $taskResult['image_ref'] : null;
            $garmentAttributes = is_array($task->input['garment_attributes'] ?? null)
                ? array_map(function (mixed $attributes) use ($context): mixed {
                    return is_array($attributes)
                        ? $this->presentAttributes($attributes, $context['taxonomy_labels'] ?? [])
                        : $attributes;
                }, $task->input['garment_attributes'])
                : [];

            return [
                'image_status' => $outputRef !== null ? 'saved' : ($task->status === 'succeeded' ? 'generated' : null),
                'generation_status' => $task->status,
                'image_ref' => $outputRef,
                'output_image_ref' => $outputRef,
                'output_image_url' => $outputRef === null ? null : $this->imageUrl($outputRef),
                'subject_image_status' => $subjectRef !== null ? 'referenced' : null,
                'subject_image_ref' => $subjectRef,
                'subject_image_url' => $subjectRef === null ? null : $this->imageUrl($subjectRef),
                'input_image_refs' => $subjectRef === null ? $garmentRefs : [$subjectRef, ...$garmentRefs],
                'input_image_urls' => $subjectRef === null
                    ? $garmentUrls
                    : array_values(array_filter([$this->imageUrl($subjectRef), ...$garmentUrls],
                        fn (mixed $url): bool => is_string($url))),
                'subject_image_urls' => $subjectUrls,
                'garment_image_refs' => $garmentRefs,
                'garment_image_urls' => $garmentUrls,
                'garment_attributes' => $garmentAttributes,
                'garment_reference_count' => count($garmentRefs),
            ];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>|null  $result
     * @return array<string, mixed>|null
     */
    private function presentResponseResult(AiTask $task, ?array $result, string $status = 'succeeded'): ?array
    {
        if ($result === null) {
            return null;
        }

        $operation = $task->operation ?? $task->input['operation'] ?? null;
        if (in_array($operation, ['mannequin_render', 'try_on'], true)) {
            $resultRef = $this->findImageRef($result);

            return [
                'image_status' => $resultRef !== null
                    ? ($status === 'succeeded' ? 'saved' : null)
                    : (isset($result['image_count']) && (int) $result['image_count'] > 0 ? 'generated' : null),
                'image_ref' => $resultRef,
                'output_image_ref' => $resultRef,
                'output_image_url' => $resultRef === null ? null : $this->imageUrl($resultRef),
                'image_count' => isset($result['image_count']) ? (int) $result['image_count'] : null,
                'images' => is_array($result['images'] ?? null) ? $result['images'] : null,
            ];
        }

        if ($operation === 'recognition' && is_array($result['attributes'] ?? null)) {
            $labels = $this->taxonomyLabels();
            $result['attributes'] = $this->presentAttributes($result['attributes'], $labels);
        }

        return $result;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function taxonomyLabels(): array
    {
        $labels = [];
        $rows = DB::table('garment_taxonomy_items')
            ->where('status', 'active')
            ->get(['type', 'code', 'label']);

        foreach ($rows as $row) {
            if (is_string($row->code) && is_string($row->label)) {
                $labels[$row->type][$row->code] = $row->label;
            }
        }

        return $labels;
    }

    /**
     * @param  array<string, mixed>|null  $attributes
     * @param  array<string, array<string, string>>  $labels
     * @return array<string, mixed>|null
     */
    private function presentAttributes(?array $attributes, array $labels): ?array
    {
        if ($attributes === null) {
            return null;
        }

        $presented = $attributes;
        $scalarFields = [
            'category' => 'category',
            'subcategory' => 'subcategory',
            'color' => 'color',
            'secondary_color' => 'color',
            'pattern' => 'pattern',
        ];
        foreach ($scalarFields as $field => $type) {
            if (is_string($attributes[$field] ?? null)) {
                $code = $attributes[$field];
                $presented[$field.'_label'] = $labels[$type][$code] ?? $code;
            }
        }

        foreach (['seasons' => 'season', 'occasions' => 'occasion'] as $field => $type) {
            if (is_array($attributes[$field] ?? null)) {
                $presented[$field.'_labels'] = array_map(
                    fn (mixed $code): mixed => is_string($code) ? ($labels[$type][$code] ?? $code) : $code,
                    $attributes[$field],
                );
            }
        }

        return $presented;
    }

    /**
     * @param  list<int>  $taskIds
     * @return array<int, array<string, int|float|null>>
     */
    private function summarizeModelCalls(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        $rows = DB::table('ai_model_calls')
            ->whereIn('ai_task_id', $taskIds)
            ->orderBy('ai_task_id')
            ->orderBy('sent_at')
            ->get(['ai_task_id', 'input_tokens', 'output_tokens', 'first_byte_ms', 'total_ms']);

        $summaries = [];
        foreach ($rows as $row) {
            $taskId = (int) $row->ai_task_id;
            $summaries[$taskId] ??= [
                'input_tokens' => null,
                'output_tokens' => null,
                'first_byte_ms' => null,
                'total_ms' => null,
            ];
            if ($row->input_tokens !== null) {
                $summaries[$taskId]['input_tokens'] = ($summaries[$taskId]['input_tokens'] ?? 0) + (int) $row->input_tokens;
            }
            if ($row->output_tokens !== null) {
                $summaries[$taskId]['output_tokens'] = ($summaries[$taskId]['output_tokens'] ?? 0) + (int) $row->output_tokens;
            }
            if ($row->total_ms !== null) {
                $summaries[$taskId]['total_ms'] = ($summaries[$taskId]['total_ms'] ?? 0) + (int) $row->total_ms;
            }
            if ($summaries[$taskId]['first_byte_ms'] === null && $row->first_byte_ms !== null) {
                $summaries[$taskId]['first_byte_ms'] = (int) $row->first_byte_ms;
            }
        }

        foreach ($summaries as $taskId => $summary) {
            $summaries[$taskId]['output_tps'] = $summary['output_tokens'] !== null
                && $summary['output_tokens'] > 0
                && $summary['total_ms'] !== null
                && $summary['total_ms'] > 0
                ? round($summary['output_tokens'] / ($summary['total_ms'] / 1000), 3)
                : null;
        }

        return $summaries;
    }

    private function presentImageSummary(AiTask $task, array $context = []): array
    {
        $operation = $task->operation ?? $task->input['operation'] ?? null;
        $result = is_array($task->result) ? $task->result : [];
        $inputRef = is_string($task->input['image_ref'] ?? null) ? $task->input['image_ref'] : null;

        if ($operation === 'recognition') {
            $url = $inputRef === null ? null : $this->imageUrl($inputRef);

            return [
                'garment_image_ref' => $inputRef,
                'garment_image_url' => $url,
                'input_image_ref' => $inputRef,
                'input_image_url' => $url,
            ];
        }

        if ($operation === 'subject_recognition') {
            $url = $inputRef === null ? null : $this->imageUrl($inputRef);

            return [
                'subject_image_ref' => $inputRef,
                'subject_image_url' => $url,
                'input_image_ref' => $inputRef,
                'input_image_url' => $url,
            ];
        }

        if ($operation === 'plan') {
            $items = is_array($result['items'] ?? null) ? $result['items'] : [];
            $ids = array_values(array_filter(array_map(
                fn (array $item): mixed => $item['garment_id'] ?? null,
                array_filter($items, fn (mixed $item): bool => is_array($item)),
            ), fn (mixed $id): bool => is_int($id) || is_string($id)));
            $garments = $context['garments'] ?? null;
            if (! is_array($garments)) {
                $garments = Garment::query()->whereKey($ids)->get(['id', 'image_ref'])->keyBy('id')->all();
            }
            $images = [];

            foreach (array_filter($items, fn (mixed $item): bool => is_array($item)) as $item) {
                $garmentId = isset($item['garment_id']) ? (int) $item['garment_id'] : null;
                $garment = $garmentId !== null ? ($garments[$garmentId] ?? null) : null;
                $garmentRef = is_object($garment)
                    ? ($garment->image_ref ?? null)
                    : (is_array($garment) ? ($garment['image_ref'] ?? null) : null);
                $ref = $garmentRef ?? ($item['image_ref'] ?? null);
                if (is_string($ref)) {
                    $images[] = [
                        'garment_id' => $garmentId,
                        'position' => $item['position'] ?? null,
                        'garment_image_ref' => $ref,
                        'garment_image_url' => $this->imageUrl($ref),
                    ];
                }
            }

            return ['garment_images' => $images, 'garment_image_urls' => array_column($images, 'garment_image_url')];
        }

        if (in_array($operation, ['mannequin_render', 'try_on'], true)) {
            $subjectRef = is_string($task->input['subject_image_ref'] ?? null)
                ? $task->input['subject_image_ref']
                : (is_string($task->input['person_image_ref'] ?? null) ? $task->input['person_image_ref'] : null);
            $garmentRefs = is_array($task->input['image_refs'] ?? null)
                ? array_values(array_filter($task->input['image_refs'], fn (mixed $ref): bool => is_string($ref)))
                : [];
            $outputRef = is_string($result['image_ref'] ?? null) ? $result['image_ref'] : null;
            $visualCall = DB::table('ai_model_calls')
                ->where('ai_task_id', $task->id)
                ->whereIn('operation', ['mannequin_render', 'try_on'])
                ->orderByDesc('sent_at')
                ->orderByDesc('id')
                ->first([
                    'processed_attachment_references',
                    'processed_attachment_status',
                    'input_mode',
                    'processed_image_count',
                ]);
            $processedRefs = null;
            $processedStatus = null;
            $inputMode = null;
            $processedImageCount = null;
            if ($visualCall !== null) {
                $inputMode = is_string($visualCall->input_mode) ? $visualCall->input_mode : null;
                $processedImageCount = is_int($visualCall->processed_image_count)
                    ? $visualCall->processed_image_count
                    : null;
                $processedStatus = is_string($visualCall->processed_attachment_status)
                    ? $visualCall->processed_attachment_status
                    : null;
                $decodedRefs = is_string($visualCall->processed_attachment_references)
                    ? json_decode($visualCall->processed_attachment_references, true)
                    : null;
                $processedRefs = is_array($decodedRefs)
                    ? array_values(array_filter($decodedRefs, fn (mixed $ref): bool => is_string($ref)))
                    : [];
                if ($processedStatus === 'available' && $processedRefs !== []) {
                    $existingRefs = array_values(array_filter(
                        $processedRefs,
                        fn (string $ref): bool => Storage::disk('public')->exists($ref),
                    ));
                    if (count($existingRefs) !== count($processedRefs)) {
                        $processedRefs = [];
                        $processedStatus = 'file_missing';
                    }
                } elseif ($processedStatus === 'available') {
                    $processedRefs = [];
                    $processedStatus = 'file_missing';
                }
            }
            $processedUrls = $processedRefs === null || $processedRefs === []
                ? []
                : array_values(array_filter(array_map(
                    fn (string $ref): ?string => $this->imageUrl($ref),
                    $processedRefs,
                )));

            return [
                'subject_image_ref' => $subjectRef,
                'subject_image_url' => $subjectRef === null ? null : $this->imageUrl($subjectRef),
                'garment_image_refs' => $garmentRefs,
                'garment_image_urls' => array_values(array_filter(array_map(fn (string $ref): ?string => $this->imageUrl($ref), $garmentRefs))),
                'output_image_ref' => $outputRef,
                'output_image_url' => $outputRef === null ? null : $this->imageUrl($outputRef),
                'generation_status' => $task->status,
                'input_photo_refs' => $processedUrls,
                'input_photo_references' => $processedRefs ?? [],
                'processed_attachment_status' => $processedStatus,
                'input_mode' => $inputMode,
                'processed_image_count' => $processedImageCount,
            ];
        }

        return [];
    }

    private function imageUrl(string $ref): ?string
    {
        if (trim($ref) === '') {
            return null;
        }

        return $ref;
    }

    private function findImageRef(array $value): ?string
    {
        foreach (['image_ref', 'generated_image_ref', 'output_image_ref', 'url'] as $key) {
            if (is_string($value[$key] ?? null) && trim($value[$key]) !== '') {
                return $value[$key];
            }
        }

        foreach ($value as $child) {
            if (is_array($child)) {
                $ref = $this->findImageRef($child);
                if ($ref !== null) {
                    return $ref;
                }
            }
            if (is_array($child)) {
                foreach ($child as $nested) {
                    if (is_array($nested)) {
                        $ref = $this->findImageRef($nested);
                        if ($ref !== null) {
                            return $ref;
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $taskIds
     * @return array<int, true>
     */
    private function staleTaskIds(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        $staleBefore = now()->subMinutes(10);
        $attemptRows = DB::table('ai_task_attempts')
            ->whereIn('ai_task_id', $taskIds)
            ->orderByDesc('ai_task_id')
            ->orderByDesc('attempt_number')
            ->orderByDesc('id')
            ->get(['ai_task_id', 'status', 'started_at']);
        $latestAttemptByTask = [];
        foreach ($attemptRows as $attempt) {
            $taskId = (int) $attempt->ai_task_id;
            $latestAttemptByTask[$taskId] ??= $attempt;
        }

        $callRows = DB::table('ai_model_calls')
            ->whereIn('ai_task_id', $taskIds)
            ->orderByDesc('ai_task_id')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->get(['ai_task_id', 'status', 'sent_at']);
        $latestCallByTask = [];
        foreach ($callRows as $call) {
            $taskId = (int) $call->ai_task_id;
            $latestCallByTask[$taskId] ??= $call;
        }

        $result = [];
        foreach ($taskIds as $taskId) {
            $taskId = (int) $taskId;
            $latestAttempt = $latestAttemptByTask[$taskId] ?? null;
            if ($latestAttempt !== null) {
                if (
                    $latestAttempt->status === 'processing'
                    && $latestAttempt->started_at !== null
                    && Carbon::parse($latestAttempt->started_at)->lessThan($staleBefore)
                ) {
                    $result[$taskId] = true;
                }

                continue;
            }

            $latestCall = $latestCallByTask[$taskId] ?? null;
            if (
                $latestCall !== null
                && $latestCall->status === 'processing'
                && $latestCall->sent_at !== null
                && Carbon::parse($latestCall->sent_at)->lessThan($staleBefore)
            ) {
                $result[$taskId] = true;
            }
        }

        return $result;
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    private function effectiveStatus(AiTask $task, array $context = []): array
    {
        if ($task->status !== 'processing') {
            return [$task->status, $task->error_code];
        }

        if (array_key_exists('stale_task_ids', $context)) {
            return isset($context['stale_task_ids'][$task->id])
                ? ['failed', 'process_interrupted']
                : [$task->status, $task->error_code];
        }

        $staleBefore = now()->subMinutes(10);
        $latestAttempt = DB::table('ai_task_attempts')
            ->where('ai_task_id', $task->id)
            ->orderByDesc('attempt_number')
            ->orderByDesc('id')
            ->first(['id', 'status', 'started_at']);

        if (
            $latestAttempt !== null
            && $latestAttempt->status === 'processing'
            && $latestAttempt->started_at !== null
            && Carbon::parse($latestAttempt->started_at)->lessThan($staleBefore)
        ) {
            return ['failed', 'process_interrupted'];
        }

        if ($latestAttempt !== null && $latestAttempt->status !== 'processing') {
            return [$task->status, $task->error_code];
        }

        $latestCallQuery = DB::table('ai_model_calls')
            ->where('ai_task_id', $task->id);
        if ($latestAttempt !== null) {
            $latestCallQuery->where('ai_task_attempt_id', $latestAttempt->id);
        }
        $latestCall = $latestCallQuery
            ->where('status', 'processing')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->first(['status', 'sent_at']);

        $staleCall = $latestCall !== null
            && $latestCall->sent_at !== null
            && Carbon::parse($latestCall->sent_at)->lessThan($staleBefore);

        return $staleCall
            ? ['failed', 'process_interrupted']
            : [$task->status, $task->error_code];
    }

    private function safeErrorCode(?string $code): ?string
    {
        return in_array($code, self::SAFE_ERROR_CODES, true) ? $code : null;
    }
}
