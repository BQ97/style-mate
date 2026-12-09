<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Shared\PaginatedRequest;

class AiTaskIndexRequest extends PaginatedRequest
{
    /**
     * 校验分页参数和可选的 AI 任务筛选条件。
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'store_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'in:pending,processing,succeeded,failed'],
            'task_type' => ['sometimes', 'in:recognition,try_on,outfit'],
        ]);
    }
}
