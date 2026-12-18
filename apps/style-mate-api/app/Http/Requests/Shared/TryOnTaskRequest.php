<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;

class TryOnTaskRequest extends BasicRequest
{
    /**
     * Validate one outfit or selected garments and a successful person subject.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'outfit_id' => ['required_without:garment_ids', 'prohibits:garment_ids', 'integer', 'min:1', 'exists:outfits,id'],
            'garment_ids' => ['required_without:outfit_id', 'prohibits:outfit_id', 'array', 'min:1', 'max:4'],
            'garment_ids.*' => ['required', 'integer', 'min:1', 'distinct', 'exists:garments,id'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'apply_as_default_subject' => ['sometimes', 'boolean'],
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
            'subject_id.required' => '请先上传并完成本人照片主体分析。',
            'subject_id.integer' => '人物主体编号格式不正确。',
            'subject_id.min' => '人物主体编号无效。',
            'apply_as_default_subject.boolean' => '应用为默认主体选项格式不正确。',
        ];
    }
}
