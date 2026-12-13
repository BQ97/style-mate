<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class SubscriptionPaymentRequest extends BasicRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'simulate_success' => ['required', 'boolean'],
        ]);
    }
}
