<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class SubscriptionOrderRequest extends BasicRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', 'min:1', 'exists:subscription_plans,id'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }
}
