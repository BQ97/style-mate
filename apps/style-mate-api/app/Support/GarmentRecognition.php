<?php

namespace App\Support;

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use Illuminate\Support\Facades\Gate;

class GarmentRecognition
{
    public function eligible(int $taskId, string $imageRef, Employee|Customer $actor, ?int $storeId): bool
    {
        $task = AiTask::query()->whereKey($taskId)->lockForUpdate()->first();

        if ($task === null || $task->task_type !== 'recognition' || $task->status !== 'succeeded' || $task->result === null || $task->is_simulated) {
            return false;
        }

        if (($task->input['image_ref'] ?? null) !== $imageRef || $task->store_id !== $storeId) {
            return false;
        }

        if (! Gate::forUser($actor)->allows('view', $task)) {
            return false;
        }

        return ! Garment::withTrashed()->where('recognition_task_id', $taskId)->exists();
    }
}
