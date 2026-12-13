<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;
use Illuminate\Validation\Rule;

class UpdateManagerRequest extends BasicRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $managerId = $this->integer('managerId');

        return [
            ...$this->routeParameterRules(),
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'nickname' => ['sometimes', 'nullable', 'string', 'max:100'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('managers', 'email')->ignore($managerId)],
            'mobile' => ['sometimes', 'string', 'regex:/^\+?[0-9]{7,20}$/', Rule::unique('managers', 'mobile')->ignore($managerId)],
            'password' => ['sometimes', 'string', 'min:8', 'max:255'],
            'role' => ['sometimes', 'in:super_admin,admin'],
            'status' => ['prohibited'],
            'remember_token' => ['prohibited'],
        ];
    }
}
