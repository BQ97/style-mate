<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;
use Illuminate\Validation\Validator;

class UpdateGarmentTaxonomyOptionRequest extends BasicRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'type' => ['prohibited'],
            'code' => ['prohibited'],
            'label' => ['sometimes', 'string', 'max:120'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);
    }

    /**
     * @return array<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasAny(['label', 'parent_id', 'status', 'sort_order'])) {
                    $validator->errors()->add('label', '请提供需要修改的选项字段。');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.in' => '选项状态只能是启用或停用。',
            'type.prohibited' => '选项类型不可修改。',
            'code.prohibited' => '选项编码不可修改。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'taxonomyId' => '选项编号',
            'parent_id' => '父级分类',
            'label' => '展示名称',
            'sort_order' => '排序',
        ];
    }
}
