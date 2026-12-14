<?php

namespace App\Support;

use App\Jobs\ProcessRecognitionTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RecognitionTaskIssuer
{
    public function __construct(
        public AiQueueGuard $queueGuard,
        public PublicImageStore $images,
        public GarmentTaxonomy $taxonomy,
    ) {}

    /**
     * @return array{0: int, 1: string|array{task_id: int, status: string, is_simulated: false}}
     */
    public function issue(Employee|Customer $actor, ?int $storeId, string $imageRef): array
    {
        if (($error = $this->queueGuard->error(60, 'text')) !== null) {
            return [503, $error];
        }

        $taxonomyVersionId = $this->taxonomy->publishedVersionId();

        if ($taxonomyVersionId === null) {
            return [503, '衣物分类规则尚未发布，请稍后重试。'];
        }

        if (! $this->images->exists($imageRef)) {
            return [422, '待识别图片引用无效或不可用，请重新上传。'];
        }

        [$task, $created] = DB::transaction(function () use ($actor, $storeId, $imageRef, $taxonomyVersionId): array {
            $actor->newQuery()->whereKey($actor->id)->lockForUpdate()->first();

            $tasks = AiTask::query()->where('task_type', 'recognition')
                ->where('store_id', $storeId)
                ->where('taxonomy_version_id', $taxonomyVersionId)
                ->where('input->image_ref', $imageRef)
                ->whereIn('status', ['pending', 'processing']);

            if ($actor instanceof Employee) {
                $tasks->where('created_by_employee_id', $actor->id);
            } else {
                $tasks->where('created_by_customer_id', $actor->id);
            }

            $existing = $tasks->first();

            if ($existing !== null) {
                return [$existing, false];
            }

            $task = AiTask::query()->create([
                'created_by_employee_id' => $actor instanceof Employee ? $actor->id : null,
                'created_by_customer_id' => $actor instanceof Customer ? $actor->id : null,
                'store_id' => $storeId,
                'taxonomy_version_id' => $taxonomyVersionId,
                'task_type' => 'recognition',
                'operation' => 'recognition',
                'status' => 'pending',
                'is_simulated' => false,
                'input' => ['image_ref' => $imageRef],
            ]);

            return [$task, true];
        });

        if ($created) {
            ProcessRecognitionTask::dispatch($task->id);
        }

        return [200, ['task_id' => $task->id, 'status' => $task->status, 'is_simulated' => false]];
    }

    public function find(int $taskId, Employee|Customer $actor, ?int $storeId): ?AiTask
    {
        $tasks = AiTask::query()->whereKey($taskId)
            ->where('task_type', 'recognition')
            ->where(function ($query): void {
                $query->where('operation', 'recognition')
                    ->orWhereNull('operation');
            })
            ->where('is_simulated', false)
            ->where('store_id', $storeId);

        if ($actor instanceof Employee) {
            $tasks->where('created_by_employee_id', $actor->id);
        } else {
            $tasks->where('created_by_customer_id', $actor->id);
        }

        $task = $tasks->first();

        if ($task !== null) {
            Gate::forUser($actor)->authorize('view', $task);
        }

        return $task;
    }

    /**
     * @return array{task_id: int, status: string, is_simulated: false, result: array<string, mixed>|null, error_code: string|null, error_message: string|null}
     */
    public function present(AiTask $task): array
    {
        return [
            'task_id' => $task->id,
            'status' => $task->status,
            'is_simulated' => false,
            'result' => $task->status === 'succeeded' ? $task->result : null,
            'error_code' => $task->status === 'failed' ? $task->error_code : null,
            'error_message' => $task->status === 'failed' ? $task->error_message : null,
        ];
    }
}
