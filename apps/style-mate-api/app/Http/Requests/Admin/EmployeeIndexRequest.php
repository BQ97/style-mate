<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Shared\PaginatedRequest;

class EmployeeIndexRequest extends PaginatedRequest
{
    /**
     * 校验分页参数和可选的员工筛选条件。
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'keyword' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'in:active,disabled'],
            'role' => ['sometimes', 'in:store_manager,employee'],
            'store_id' => ['sometimes', 'integer', 'min:1'],
        ]);
    }
}
