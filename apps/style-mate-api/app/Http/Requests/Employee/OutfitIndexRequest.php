<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\Shared\PaginatedRequest;

class OutfitIndexRequest extends PaginatedRequest
{
    /**
     * Validate employee outfit history pagination and an optional status filter.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'status' => ['sometimes', 'in:draft,saved'],
        ]);
    }

    /**
     * Explain unsupported outfit status filters.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.in' => '搭配方案状态筛选值不合法。',
        ];
    }
}
