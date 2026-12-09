<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\Shared\PaginatedRequest;

class JoinRequestIndexRequest extends PaginatedRequest
{
    /**
     * Validate pagination and an optional application status filter.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'status' => ['sometimes', 'in:pending,active,rejected,removed'],
        ]);
    }

    /**
     * Explain an unsupported application status filter.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.in' => '申请状态筛选值不合法。',
        ];
    }
}
