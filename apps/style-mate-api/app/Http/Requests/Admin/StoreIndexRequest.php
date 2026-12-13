<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Shared\PaginatedRequest;

class StoreIndexRequest extends PaginatedRequest
{
    /**
     * 校验分页参数和可选的门店名称关键词。
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'keyword' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
    }
}
