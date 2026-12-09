<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\BasicRequest;

class UpdateProfileRequest extends BasicRequest
{
    /**
     * Validate editable customer profile fields; identity and phone are server-controlled.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'nickname' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Use customer-facing field labels in validation errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return parent::attributes();
    }
}
