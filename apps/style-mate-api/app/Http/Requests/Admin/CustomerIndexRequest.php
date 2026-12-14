<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Shared\PaginatedRequest;

class CustomerIndexRequest extends PaginatedRequest
{
    /**
     * 校验分页参数和可选的顾客筛选条件。
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'keyword' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'in:active,disabled'],
        ]);
    }
}
