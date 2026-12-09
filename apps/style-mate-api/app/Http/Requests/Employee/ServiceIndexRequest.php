<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\Shared\PaginatedRequest;

class ServiceIndexRequest extends PaginatedRequest
{
    /**
     * Validate service-history pagination and optional date bounds.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'created_from' => ['sometimes', 'date'],
            'created_to' => ['sometimes', 'date', 'after_or_equal:created_from'],
        ]);
    }

    /**
     * Explain invalid service-history date filters.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'created_from.date' => '服务开始日期格式不正确。',
            'created_to.date' => '服务结束日期格式不正确。',
            'created_to.after_or_equal' => '服务结束日期不能早于开始日期。',
        ];
    }
}
