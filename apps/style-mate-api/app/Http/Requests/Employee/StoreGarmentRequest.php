<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;
use App\Support\GarmentTaxonomy;

class StoreGarmentRequest extends BasicRequest
{
    /**
     * Validate garment attributes; store and creator IDs are assigned by the server.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(GarmentTaxonomy $taxonomy): array
    {
        return [
            'image_ref' => ['required', 'string', 'max:2048'],
            'recognition_task_id' => ['nullable', 'integer', 'min:1', 'exists:ai_tasks,id'],
            'category' => ['required', 'string', 'max:50', ...$taxonomy->validationRule('category')],
            'subcategory' => ['nullable', 'string', 'max:100', ...$taxonomy->validationRule('subcategory', $this->input('category'))],
            'color' => ['nullable', 'string', 'max:50', ...$taxonomy->validationRule('color')],
            'secondary_color' => ['nullable', 'string', 'max:50', ...$taxonomy->validationRule('color')],
            'pattern' => ['nullable', 'string', 'max:100', ...$taxonomy->validationRule('pattern')],
            'gender' => ['nullable', 'string', 'in:male,female,unisex'],
            'top_role' => ['nullable', 'string', 'in:base,inner,outer,both'],
            'seasons' => ['sometimes', 'array'],
            'seasons.*' => ['string', 'max:50', ...$taxonomy->validationRule('season')],
            'occasions' => ['sometimes', 'array'],
            'occasions.*' => ['string', 'max:100', ...$taxonomy->validationRule('occasion')],
            'source' => ['required', 'in:manual,recognition,store_product'],
            'size' => ['nullable', 'string', 'max:50'],
            'brand' => ['nullable', 'string', 'max:100'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'sale_status' => ['nullable', 'in:available,unavailable,unknown'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Provide field-specific garment validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'category.required' => '衣物类别不能为空。',
            'category.max' => '衣物类别不能超过 50 个字符。',
            'source.required' => '请选择衣物来源。',
            'source.in' => '衣物来源不合法。',
            'gender.in' => '衣物适用性别不合法。',
            'top_role.in' => '上身穿着角色不合法。',
            'price.numeric' => '价格必须是数字。',
            'price.min' => '价格不能小于 0。',
            'sale_status.in' => '可售状态不合法。',
        ];
    }
}
