<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;
use App\Support\GarmentTaxonomy;

class OutfitGenerationRequest extends BasicRequest
{
    /**
     * Validate outfit-generation conditions without accepting ownership fields.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(GarmentTaxonomy $taxonomy): array
    {
        return array_merge($this->routeParameterRules(), [
            'source' => ['required', 'in:personal_wardrobe,store_wardrobe,store_products,mixed'],
            'plan_gender' => ['required', 'in:male,female'],
            'occasion' => ['required', 'string', 'max:100', ...$taxonomy->validationRule('occasion')],
            'style' => ['nullable', 'string', 'max:100'],
            'budget_max' => ['nullable', 'numeric', 'min:0'],
            'seasons' => ['sometimes', 'array'],
            'seasons.*' => ['string', 'max:50', ...$taxonomy->validationRule('season')],
            'preferred_colors' => ['sometimes', 'array'],
            'preferred_colors.*' => ['string', 'max:50', ...$taxonomy->validationRule('color')],
            'excluded_colors' => ['sometimes', 'array'],
            'excluded_colors.*' => ['string', 'max:50', ...$taxonomy->validationRule('color')],
            'garment_ids' => ['sometimes', 'array', 'max:20'],
            'garment_ids.*' => ['integer', 'min:1', 'distinct', 'exists:garments,id'],
        ]);
    }

    /**
     * Explain invalid outfit-generation conditions.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'source.required' => '请选择搭配来源。',
            'source.in' => '搭配来源不受支持。',
            'plan_gender.required' => '请选择男装或女装方案。',
            'plan_gender.in' => '方案类型只能是男装或女装。',
            'occasion.required' => '请填写搭配场合。',
            'occasion.max' => '搭配场合不能超过 100 个字符。',
            'budget_max.numeric' => '预算上限必须是数字。',
            'budget_max.min' => '预算上限不能小于 0。',
            'seasons.array' => '适用季节必须以数组形式提交。',
            'preferred_colors.array' => '偏好颜色必须以数组形式提交。',
            'excluded_colors.array' => '排除颜色必须以数组形式提交。',
            'garment_ids.array' => '衣物编号必须以数组形式提交。',
            'garment_ids.max' => '一次最多指定 20 件衣物。',
            'garment_ids.*.exists' => '所选衣物不存在。',
        ];
    }
}
