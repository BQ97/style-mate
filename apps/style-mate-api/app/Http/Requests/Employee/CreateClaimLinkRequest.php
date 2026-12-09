<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class CreateClaimLinkRequest extends BasicRequest
{
    /**
     * Validate a future expiry time for a new service-claim link.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'expires_at' => ['required', 'date', 'after:now'],
        ]);
    }

    /**
     * Explain invalid claim-link expiry input.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'expires_at.required' => '请填写领取入口失效时间。',
            'expires_at.date' => '领取入口失效时间格式不正确。',
            'expires_at.after' => '领取入口失效时间必须晚于当前时间。',
        ];
    }
}
