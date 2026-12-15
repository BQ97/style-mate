<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class OutfitStoreRequest extends BasicRequest
{
    /**
     * Validate an employee-owned outfit draft and its selected garments.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:200'],
            'conditions' => ['sometimes', 'array'],
            'description' => ['nullable', 'string', 'max:5000'],
            'plan_gender' => ['required', 'in:male,female'],
            'items' => ['required', 'array', 'min:1', 'max:12'],
            'items.*.garment_id' => ['nullable', 'integer', 'min:1', 'exists:garments,id'],
            'items.*.position' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * Explain invalid outfit-draft input.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'plan_gender.required' => '请选择男装或女装方案。',
            'plan_gender.in' => '方案类型只能是男装或女装。',
            'items.required' => '搭配方案至少需要一个单品。',
            'items.array' => '搭配单品必须以数组形式提交。',
            'items.min' => '搭配方案至少需要一个单品。',
            'items.max' => '一个方案最多包含 12 个单品。',
            'items.*.garment_id.exists' => '所选单品不存在。',
            'items.*.position.required' => '请提供每个单品的排序位置。',
            'items.*.position.integer' => '单品排序位置必须是整数。',
            'items.*.position.min' => '单品排序位置不能小于 0。',
        ];
    }
}
