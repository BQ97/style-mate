<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class AcceptInvitationRequest extends BasicRequest
{
    /**
     * Validate the one-time invitation token submitted by an employee.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:32', 'max:128'],
        ];
    }

    /**
     * Avoid exposing invitation-token validation details beyond the input error.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'token.required' => '请提供门店邀请凭证。',
            'token.min' => '门店邀请凭证格式不正确。',
            'token.max' => '门店邀请凭证格式不正确。',
        ];
    }
}
