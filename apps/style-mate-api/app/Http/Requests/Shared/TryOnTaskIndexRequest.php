<?php

namespace App\Http\Requests\Shared;

class TryOnTaskIndexRequest extends PaginatedRequest
{
    /**
     * Validate try-on history pagination and an optional outfit filter.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'outfit_id' => ['sometimes', 'integer', 'min:1'],
        ]);
    }

    /**
     * Explain invalid outfit filters.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'outfit_id.integer' => '搭配方案编号必须是整数。',
            'outfit_id.min' => '搭配方案编号无效。',
        ];
    }
}
