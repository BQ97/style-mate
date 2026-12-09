<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;

class RouteParametersRequest extends BasicRequest
{
    /**
     * Validate route identifiers before the controller uses them.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return $this->routeParameterRules();
    }

    /**
     * Use route parameter names in validation errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return parent::attributes();
    }

    /**
     * Explain route-token length errors without exposing the token value.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'token.min' => '领取凭证长度不能少于:min个字符。',
        ];
    }
}
