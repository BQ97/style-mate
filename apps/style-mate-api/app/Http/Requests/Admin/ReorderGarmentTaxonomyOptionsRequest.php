<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class ReorderGarmentTaxonomyOptionsRequest extends BasicRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'string', 'in:category,subcategory,color,pattern,season,occasion'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'ids.required' => '请提供排序后的选项编号列表。',
            'ids.*.distinct' => '排序选项编号不能重复。',
            'type.in' => '选项类型不合法。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'parent_id' => '父级分类',
            'ids' => '选项编号列表',
        ];
    }
}
