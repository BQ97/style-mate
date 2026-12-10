<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;

class TryOnTaskRequest extends BasicRequest
{
    /**
     * Validate one outfit or selected garments and a private person-image reference.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'outfit_id' => ['required_without:garment_ids', 'prohibits:garment_ids', 'integer', 'min:1', 'exists:outfits,id'],
            'garment_ids' => ['required_without:outfit_id', 'prohibits:outfit_id', 'array', 'min:1', 'max:4'],
            'garment_ids.*' => ['required', 'integer', 'min:1', 'distinct', 'exists:garments,id'],
            'person_image_ref' => ['required', 'string', 'max:2048'],
        ];
    }

    /**
     * Explain invalid try-on task input.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'outfit_id.required_without' => '请选择搭配方案或衣物。',
            'outfit_id.prohibits' => '搭配方案与衣物列表只能选择一种。',
            'outfit_id.exists' => '所选搭配方案不存在。',
            'garment_ids.required_without' => '请选择搭配方案或至少一件衣物。',
            'garment_ids.prohibits' => '搭配方案与衣物列表只能选择一种。',
            'garment_ids.array' => '衣物编号必须以数组形式提交。',
            'garment_ids.min' => '虚拟试穿至少需要一件衣物。',
            'garment_ids.max' => '一次最多选择 4 件衣物。',
            'garment_ids.*.integer' => '衣物编号必须是整数。',
            'garment_ids.*.exists' => '所选衣物不存在。',
            'person_image_ref.required' => '请提供本人照片引用。',
            'person_image_ref.string' => '人物图片引用格式不正确。',
            'person_image_ref.max' => '人物图片引用长度不能超过 2048 个字符。',
        ];
    }
}
