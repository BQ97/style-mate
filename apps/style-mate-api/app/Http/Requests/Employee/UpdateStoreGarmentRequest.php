<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;
use App\Http\Requests\Shared\ValidatesGarmentTitle;
use App\Support\GarmentTaxonomy;

class UpdateStoreGarmentRequest extends BasicRequest
{
    use ValidatesGarmentTitle;

    /**
     * Validate partial garment updates and the route garment identifier.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(GarmentTaxonomy $taxonomy): array
    {
        $parentId = $this->filled('category_id') ? $this->integer('category_id') : null;

        return array_merge($this->routeParameterRules(), [
            'title' => $this->garmentTitleRules(false),
            'image_ref' => ['sometimes', 'string', 'max:2048'],
            'category_id' => ['sometimes', 'required', ...$taxonomy->validationRule('category')],
            'subcategory_id' => ['sometimes', 'nullable', ...$taxonomy->validationRule('subcategory', $parentId)],
            'color_id' => ['sometimes', 'nullable', ...$taxonomy->validationRule('color')],
            'secondary_color_id' => ['sometimes', 'nullable', ...$taxonomy->validationRule('color')],
            'pattern_id' => ['sometimes', 'nullable', ...$taxonomy->validationRule('pattern')],
            'gender' => ['sometimes', 'nullable', 'string', 'in:male,female,unisex'],
            'top_role' => ['sometimes', 'nullable', 'string', 'in:base,inner,outer,both'],
            'season_ids' => ['sometimes', 'array', 'max:20'],
            'season_ids.*' => ['integer', 'distinct', ...$taxonomy->validationRule('season')],
            'occasion_ids' => ['sometimes', 'array', 'max:20'],
            'occasion_ids.*' => ['integer', 'distinct', ...$taxonomy->validationRule('occasion')],
            'size' => ['sometimes', 'nullable', 'string', 'max:50'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:100'],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'sale_status' => ['sometimes', 'nullable', 'in:available,unavailable,unknown'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);
    }

    /**
     * Explain invalid partial garment updates.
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
            'gender.in' => '衣物适用性别不合法。',
            'top_role.in' => '上身穿着角色不合法。',
            'price.numeric' => '价格必须是数字。',
            'price.min' => '价格不能小于 0。',
            'sale_status.in' => '可售状态不合法。',
        ];
    }
}
