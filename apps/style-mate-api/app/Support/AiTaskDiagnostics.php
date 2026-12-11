<?php

namespace App\Support;

use App\Models\AiTask;
use Illuminate\Pagination\LengthAwarePaginator;

class AiTaskDiagnostics
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(array $filters): LengthAwarePaginator
    {
        $query = AiTask::query()->with(['createdByEmployee:id,name,nickname', 'createdByCustomer:id,name,nickname']);

        foreach (['store_id', 'status', 'task_type'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        return $query->orderByDesc('id')->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (AiTask $task): array => $this->present($task));

    }

    /**
     * @return array<string, mixed>
     */
    public function present(AiTask $task): array
    {
        return [
            ...$task->only(['id', 'store_id', 'outfit_id', 'task_type', 'status', 'is_simulated', 'error_code', 'error_message', 'created_at', 'updated_at']),
            'operation' => $task->input['operation'] ?? null,
            'creator' => $task->created_by_employee_id !== null
                ? ['type' => 'employee', 'id' => $task->created_by_employee_id, 'name' => $task->createdByEmployee?->name]
                : ['type' => 'customer', 'id' => $task->created_by_customer_id, 'name' => $task->createdByCustomer?->name],
        ];
    }
}
