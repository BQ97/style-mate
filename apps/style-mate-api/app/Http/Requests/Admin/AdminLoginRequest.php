<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class AdminLoginRequest extends BasicRequest
{
    /**
     * 校验管理员登录凭证。
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Translate administrator login fields in validation messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'username' => '用户名',
            'password' => '密码',
        ];
    }
}
