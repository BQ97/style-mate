<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;

class PaginatedRequest extends BasicRequest
{
    /**
     * Validate common pagination query parameters and numeric route identifiers.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'current_page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
    }

    /**
     * Provide pagination field labels in validation messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'page' => '页码',
            'current_page' => '页码',
            'per_page' => '每页数量',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'per_page' => $this->input('per_page', 20),
            'current_page' => $this->input('current_page', $this->input('page', 1)),
        ]);
    }
}
