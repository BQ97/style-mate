<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class CreateInvitationRequest extends BasicRequest
{
    /**
     * Validate the invitation expiry requested by the store manager.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'expires_at' => ['required', 'date', 'after:now'],
        ];
    }

    /**
     * Explain invalid invitation expiry input.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'expires_at.required' => '请填写邀请失效时间。',
            'expires_at.date' => '邀请失效时间格式不正确。',
            'expires_at.after' => '邀请失效时间必须晚于当前时间。',
        ];
    }
}
