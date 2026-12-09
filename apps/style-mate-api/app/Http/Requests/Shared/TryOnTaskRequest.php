<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;

class TryOnTaskRequest extends BasicRequest
{
    /**
     * Validate selected garments and the simulated person-image reference.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'garment_ids' => ['required', 'array', 'min:1', 'max:4'],
            'garment_ids.*' => ['required', 'integer', 'min:1', 'exists:garments,id'],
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
            'garment_ids.required' => '请至少选择一件衣物。',
            'garment_ids.array' => '衣物编号必须以数组形式提交。',
            'garment_ids.min' => '虚拟试穿至少需要一件衣物。',
            'garment_ids.max' => '一次最多选择 4 件衣物。',
            'garment_ids.*.integer' => '衣物编号必须是整数。',
            'garment_ids.*.exists' => '所选衣物不存在。',
            'person_image_ref.required' => '请提供模拟人物图片引用。',
            'person_image_ref.string' => '人物图片引用格式不正确。',
            'person_image_ref.max' => '人物图片引用长度不能超过 2048 个字符。',
        ];
    }
}
