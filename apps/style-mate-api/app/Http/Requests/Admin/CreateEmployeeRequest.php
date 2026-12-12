<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class CreateEmployeeRequest extends BasicRequest
{
    public function rules(): array
    {
        return [
            'mobile' => ['required', 'string', 'regex:/^\+?[0-9]{7,20}$/', 'unique:employees,mobile'],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'nickname' => ['sometimes', 'nullable', 'string', 'max:100'],
            'mini_appid' => ['prohibited'], 'mini_openid' => ['prohibited'],
            'serv_appid' => ['prohibited'], 'serv_openid' => ['prohibited'], 'unionid' => ['prohibited'],
            'role' => ['prohibited'], 'status' => ['prohibited'],
        ];
    }
}
