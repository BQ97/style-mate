<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\Shared\PaginatedRequest;

class GarmentIndexRequest extends PaginatedRequest
{
    /**
     * Validate store wardrobe filters and pagination.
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
            'source' => ['sometimes', 'in:manual,recognition,store_product'],
        ]);
    }

    /**
     * Explain invalid wardrobe filters.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'source.in' => '衣物来源筛选值不合法。',
        ];
    }
}
