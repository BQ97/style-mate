<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Shared\PaginatedRequest;

class ManagerIndexRequest extends PaginatedRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'keyword' => ['sometimes', 'string', 'max:100'],
            'status' => ['sometimes', 'in:active,disabled'],
            'role' => ['sometimes', 'string', 'max:50'],
        ]);
    }
}
