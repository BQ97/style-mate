<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\Shared\PaginatedRequest;

class GarmentIndexRequest extends PaginatedRequest
{
    /**
     * Validate personal wardrobe filters and pagination.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'category' => ['sometimes', 'string', 'max:50'],
            'color' => ['sometimes', 'string', 'max:50'],
            'season' => ['sometimes', 'string', 'max:50'],
            'occasion' => ['sometimes', 'string', 'max:100'],
            'source' => ['sometimes', 'in:manual,recognition'],
        ]);
    }

    /**
     * Explain invalid personal wardrobe filters.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'source.in' => '个人衣物来源筛选值不合法。',
        ];
    }
}
