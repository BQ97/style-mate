<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;

class WechatPhoneLoginRequest extends BasicRequest
{
    /**
     * Require the one-time codes returned by the two WeChat authorization steps.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'login_code' => ['required', 'string', 'max:255'],
            'phone_code' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Give actionable messages for missing or malformed login credentials.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'login_code.required' => '微信登录凭证不能为空。',
            'login_code.string' => '微信登录凭证格式不正确。',
            'phone_code.required' => '手机号授权凭证不能为空。',
            'phone_code.string' => '手机号授权凭证格式不正确。',
        ];
    }
}
