<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;
use App\Support\GarmentTaxonomy;

class UpdateStoreGarmentRequest extends BasicRequest
{
    /**
     * Validate partial garment updates and the route garment identifier.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(GarmentTaxonomy $taxonomy): array
    {
        return array_merge($this->routeParameterRules(), [
            'image_ref' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'category' => ['sometimes', 'required', 'string', 'max:50', ...$taxonomy->validationRule('category')],
            'subcategory' => ['sometimes', 'nullable', 'string', 'max:100', ...$taxonomy->validationRule('subcategory', $this->input('category'))],
            'color' => ['sometimes', 'nullable', 'string', 'max:50', ...$taxonomy->validationRule('color')],
            'secondary_color' => ['sometimes', 'nullable', 'string', 'max:50', ...$taxonomy->validationRule('color')],
            'pattern' => ['sometimes', 'nullable', 'string', 'max:100', ...$taxonomy->validationRule('pattern')],
            'seasons' => ['sometimes', 'array'],
            'seasons.*' => ['string', 'max:50', ...$taxonomy->validationRule('season')],
            'occasions' => ['sometimes', 'array'],
            'occasions.*' => ['string', 'max:100', ...$taxonomy->validationRule('occasion')],
            'size' => ['sometimes', 'nullable', 'string', 'max:50'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:100'],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'sale_status' => ['sometimes', 'nullable', 'in:available,unavailable,unknown'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);
    }

    /**
     * Explain invalid partial garment updates.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'category.required' => '衣物类别不能为空。',
            'price.numeric' => '价格必须是数字。',
            'price.min' => '价格不能小于 0。',
            'sale_status.in' => '可售状态不合法。',
        ];
    }
}
