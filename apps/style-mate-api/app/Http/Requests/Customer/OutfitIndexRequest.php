<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\Shared\PaginatedRequest;

class OutfitIndexRequest extends PaginatedRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->has('favorited')) {
            $this->merge([
                'favorited' => filter_var($this->input('favorited'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            ]);
        }
    }

    /**
     * Validate outfit history pagination and an optional status filter.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'status' => ['sometimes', 'in:draft,saved'],
            'favorited' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * Explain unsupported outfit status filters.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.in' => '搭配方案状态筛选值不合法。',
        ];
    }
}
