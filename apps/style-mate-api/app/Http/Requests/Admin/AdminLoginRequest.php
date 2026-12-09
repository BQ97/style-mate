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
            'email' => ['required_without:mobile', 'nullable', 'email'],
            'mobile' => ['required_without:email', 'nullable', 'string', 'max:32'],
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
            'email' => '邮箱',
            'mobile' => '手机号',
            'password' => '密码',
        ];
    }
}
