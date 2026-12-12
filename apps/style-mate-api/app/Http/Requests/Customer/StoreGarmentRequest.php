<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\BasicRequest;
use App\Support\GarmentTaxonomy;

class StoreGarmentRequest extends BasicRequest
{
    /**
     * Validate personal garment attributes; customer and ownership IDs are server-controlled.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(GarmentTaxonomy $taxonomy): array
    {
        return [
            'image_ref' => ['nullable', 'string', 'max:2048'],
            'recognition_task_id' => ['required_if:source,recognition', 'prohibited_unless:source,recognition', 'integer', 'min:1', 'exists:ai_tasks,id'],
            'category' => ['required', 'string', 'max:50', ...$taxonomy->validationRule('category')],
            'subcategory' => ['nullable', 'string', 'max:100', ...$taxonomy->validationRule('subcategory', $this->input('category'))],
            'color' => ['nullable', 'string', 'max:50', ...$taxonomy->validationRule('color')],
            'secondary_color' => ['nullable', 'string', 'max:50', ...$taxonomy->validationRule('color')],
            'pattern' => ['nullable', 'string', 'max:100', ...$taxonomy->validationRule('pattern')],
            'seasons' => ['sometimes', 'array'],
            'seasons.*' => ['string', 'max:50', ...$taxonomy->validationRule('season')],
            'occasions' => ['sometimes', 'array'],
            'occasions.*' => ['string', 'max:100', ...$taxonomy->validationRule('occasion')],
            'source' => ['required', 'in:manual,recognition'],
            'size' => ['nullable', 'string', 'max:50'],
            'brand' => ['nullable', 'string', 'max:100'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Explain invalid personal garment input.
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
            'source.in' => '个人衣物来源只能是手动录入或识别确认。',
            'price.numeric' => '价格必须是数字。',
            'price.min' => '价格不能小于 0。',
        ];
    }
}
