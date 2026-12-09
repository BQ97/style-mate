<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\Shared\OutfitGenerationRequest as BaseOutfitGenerationRequest;

class OutfitGenerationRequest extends BaseOutfitGenerationRequest
{
    /**
     * Restrict employee generation sources to this store's closet and products.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'source' => ['required', 'in:store_wardrobe,store_products,mixed'],
        ]);
    }

    /**
     * Explain source values not available to employees.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'source.in' => '员工搭配只能使用当前门店衣橱或门店商品。',
        ];
    }
}
