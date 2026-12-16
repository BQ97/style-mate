<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class CreateGarmentTaxonomyOptionRequest extends BasicRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'string', 'in:category,subcategory,color,pattern,season,occasion'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'code' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/'],
            'label' => ['required', 'string', 'max:120'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'code.regex' => '编码只能使用小写字母、数字和下划线，并以字母开头。',
            'type.in' => '选项类型不合法。',
            'status.in' => '选项状态只能是启用或停用。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'type' => '选项类型',
            'parent_id' => '父级分类',
            'code' => '选项编码',
            'label' => '展示名称',
            'sort_order' => '排序',
        ];
    }
}
