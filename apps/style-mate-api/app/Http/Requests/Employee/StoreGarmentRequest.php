<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;
use App\Http\Requests\Shared\ValidatesGarmentTitle;
use App\Support\GarmentTaxonomy;

class StoreGarmentRequest extends BasicRequest
{
    use ValidatesGarmentTitle;

    /**
     * Validate garment attributes; store and creator IDs are assigned by the server.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(GarmentTaxonomy $taxonomy): array
    {
        $parentId = $this->filled('category_id') ? $this->integer('category_id') : null;

        return [
            'title' => $this->garmentTitleRules(true),
            'image_ref' => ['required', 'string', 'max:2048'],
            'recognition_task_id' => ['nullable', 'integer', 'min:1', 'exists:ai_tasks,id'],
            'category_id' => ['required', ...$taxonomy->validationRule('category')],
            'subcategory_id' => ['nullable', ...$taxonomy->validationRule('subcategory', $parentId)],
            'color_id' => ['nullable', ...$taxonomy->validationRule('color')],
            'secondary_color_id' => ['nullable', ...$taxonomy->validationRule('color')],
            'pattern_id' => ['nullable', ...$taxonomy->validationRule('pattern')],
            'gender' => ['nullable', 'string', 'in:male,female,unisex'],
            'top_role' => ['nullable', 'string', 'in:base,inner,outer,both'],
            'season_ids' => ['sometimes', 'array', 'max:20'],
            'season_ids.*' => ['integer', 'distinct', ...$taxonomy->validationRule('season')],
            'occasion_ids' => ['sometimes', 'array', 'max:20'],
            'occasion_ids.*' => ['integer', 'distinct', ...$taxonomy->validationRule('occasion')],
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
            'category_id.required' => '衣物类别不能为空。',
            'category_id.exists' => '衣物类别不存在或已停用。',
            'subcategory_id.exists' => '衣物二级分类不存在、已停用或不属于所选类别。',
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
