<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class UpdateEmployeeRequest extends BasicRequest
{
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'nickname' => ['sometimes', 'nullable', 'string', 'max:100'],
            'role' => ['sometimes', 'required', 'in:employee,store_manager'],
            'mobile' => ['prohibited'], 'mini_appid' => ['prohibited'], 'mini_openid' => ['prohibited'],
            'serv_appid' => ['prohibited'], 'serv_openid' => ['prohibited'], 'unionid' => ['prohibited'],
            'status' => ['prohibited'],
        ]);
    }
}
