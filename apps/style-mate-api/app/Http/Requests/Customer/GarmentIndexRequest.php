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
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'color_id' => ['sometimes', 'integer', 'min:1'],
            'season_id' => ['sometimes', 'integer', 'min:1'],
            'occasion_id' => ['sometimes', 'integer', 'min:1'],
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
