<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\Shared\PaginatedRequest;

class ProductIndexRequest extends PaginatedRequest
{
    /**
     * Validate store-product filters and pagination.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'color_id' => ['sometimes', 'integer', 'min:1'],
            'min_price' => ['sometimes', 'numeric', 'min:0'],
            'max_price' => ['sometimes', 'numeric', 'min:0', 'gte:min_price'],
            'sale_status' => ['sometimes', 'in:available,unavailable,unknown'],
        ]);
    }

    /**
     * Explain product filter validation failures.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'min_price.numeric' => '最低价格必须是数字。',
            'min_price.min' => '最低价格不能小于 0。',
            'max_price.numeric' => '最高价格必须是数字。',
            'max_price.min' => '最高价格不能小于 0。',
            'max_price.gte' => '最高价格不能低于最低价格。',
            'sale_status.in' => '商品可售状态筛选值不合法。',
        ];
    }
}
