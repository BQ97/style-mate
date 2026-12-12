<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\Shared\OutfitGenerationRequest as BaseOutfitGenerationRequest;
use App\Support\GarmentTaxonomy;

class OutfitGenerationRequest extends BaseOutfitGenerationRequest
{
    /**
     * Restrict consumer generation sources to personal wardrobe and selected store products.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(GarmentTaxonomy $taxonomy): array
    {
        return array_merge(parent::rules($taxonomy), [
            'source' => ['required', 'in:personal_wardrobe,store_products,mixed'],
        ]);
    }

    /**
     * Explain unsupported consumer outfit sources.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'source.in' => '客户端搭配只能使用个人衣橱和已选门店商品。',
        ];
    }
}
