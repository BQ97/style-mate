<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class SaveGarmentTaxonomyRequest extends BasicRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'categories' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'categories.*' => ['required', 'array:code,label,sort_order,subcategories'],
            'categories.*.code' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct:strict'],
            'categories.*.label' => ['required', 'string', 'max:120'],
            'categories.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'categories.*.subcategories' => ['sometimes', 'array', 'list', 'max:100'],
            'categories.*.subcategories.*' => ['required', 'array:code,label,sort_order'],
            'categories.*.subcategories.*.code' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct:strict'],
            'categories.*.subcategories.*.label' => ['required', 'string', 'max:120'],
            'categories.*.subcategories.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'colors' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'colors.*' => ['required', 'array:code,label,sort_order'],
            'colors.*.code' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct:strict'],
            'colors.*.label' => ['required', 'string', 'max:120'],
            'colors.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'patterns' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'patterns.*' => ['required', 'array:code,label,sort_order'],
            'patterns.*.code' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct:strict'],
            'patterns.*.label' => ['required', 'string', 'max:120'],
            'patterns.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'seasons' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'seasons.*' => ['required', 'array:code,label,sort_order'],
            'seasons.*.code' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct:strict'],
            'seasons.*.label' => ['required', 'string', 'max:120'],
            'seasons.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'occasions' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'occasions.*' => ['required', 'array:code,label,sort_order'],
            'occasions.*.code' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct:strict'],
            'occasions.*.label' => ['required', 'string', 'max:120'],
            'occasions.*.sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
