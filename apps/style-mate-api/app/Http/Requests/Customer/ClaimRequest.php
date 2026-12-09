<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\BasicRequest;

class ClaimRequest extends BasicRequest
{
    /**
     * Require explicit consumer confirmation for the claim-link token in the route.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'confirmed' => ['required', 'accepted'],
        ]);
    }

    /**
     * Explain a missing or declined claim confirmation.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'confirmed.required' => '请确认领取该搭配方案。',
            'confirmed.accepted' => '确认后才能领取搭配方案。',
        ];
    }
}
