<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class CreateManagerRequest extends BasicRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'nickname' => ['sometimes', 'nullable', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:managers,email'],
            'mobile' => ['required', 'string', 'regex:/^\+?[0-9]{7,20}$/', 'unique:managers,mobile'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'role' => ['sometimes', 'in:super_admin,admin'],
            'status' => ['prohibited'],
            'remember_token' => ['prohibited'],
        ];
    }
}
