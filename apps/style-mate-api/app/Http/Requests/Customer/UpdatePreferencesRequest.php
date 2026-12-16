<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\BasicRequest;
use App\Support\GarmentTaxonomy;

class UpdatePreferencesRequest extends BasicRequest
{
    /**
     * Validate optional customer styling preferences.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(GarmentTaxonomy $taxonomy): array
    {
        return [
            'occasion_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'occasion_ids.*' => ['integer', 'distinct', ...$taxonomy->validationRule('occasion')],
            'styles' => ['sometimes', 'nullable', 'array', 'max:20'],
            'styles.*' => ['string', 'max:100'],
            'preferred_color_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'preferred_color_ids.*' => ['integer', 'distinct', ...$taxonomy->validationRule('color')],
            'avoided_color_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'avoided_color_ids.*' => ['integer', 'distinct', ...$taxonomy->validationRule('color')],
            'season_ids' => ['sometimes', 'nullable', 'array', 'max:4'],
            'season_ids.*' => ['integer', 'distinct', ...$taxonomy->validationRule('season')],
            'budget_max' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'size_preferences' => ['sometimes', 'nullable', 'array', 'max:20'],
            'size_preferences.*' => ['string', 'max:50'],
        ];
    }

    /**
     * Explain invalid preference fields.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'occasion_ids.array' => '常见场合必须以数组形式提交。',
            'styles.array' => '穿搭风格必须以数组形式提交。',
            'preferred_color_ids.array' => '偏好颜色必须以数组形式提交。',
            'avoided_color_ids.array' => '避免颜色必须以数组形式提交。',
            'season_ids.array' => '适用季节必须以数组形式提交。',
            'budget_max.numeric' => '预算上限必须是数字。',
            'budget_max.min' => '预算上限不能小于 0。',
            'size_preferences.array' => '尺码偏好必须以数组形式提交。',
        ];
    }
}
