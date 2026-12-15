<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class OutfitUpdateRequest extends BasicRequest
{
    /**
     * Validate editable draft fields and the route outfit identifier.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'conditions' => ['sometimes', 'array'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'plan_gender' => ['sometimes', 'required', 'in:male,female'],
            'items' => ['sometimes', 'array', 'min:1', 'max:12'],
            'items.*.garment_id' => ['nullable', 'integer', 'min:1', 'exists:garments,id'],
            'items.*.position' => ['required_with:items', 'integer', 'min:0'],
        ]);
    }

    /**
     * Explain invalid draft update input.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'plan_gender.required' => '请选择男装或女装方案。',
            'plan_gender.in' => '方案类型只能是男装或女装。',
            'items.min' => '搭配方案至少需要一个单品。',
            'items.max' => '一个方案最多包含 12 个单品。',
            'items.*.garment_id.exists' => '所选单品不存在。',
            'items.*.position.required_with' => '更新单品时必须提供排序位置。',
            'items.*.position.integer' => '单品排序位置必须是整数。',
            'items.*.position.min' => '单品排序位置不能小于 0。',
        ];
    }
}
