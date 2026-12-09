<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class UpdateProfileRequest extends BasicRequest
{
    /**
     * Validate editable employee profile fields; identity and role remain server-controlled.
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
     * Provide employee profile field labels.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return parent::attributes();
    }
}
