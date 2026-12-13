<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class SaveSubscriptionPlanRequest extends BasicRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return array_merge($this->routeParameterRules(), [
            'code' => $this->isMethod('post')
                ? ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:subscription_plans,code']
                : ['prohibited'],
            'name' => [$required, 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'duration_label' => [$required, 'string', 'max:100'],
            'duration_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'benefits' => ['sometimes', 'array', 'list', 'max:100'],
            'benefits.*' => ['required', 'string', 'max:500'],
            'display_price' => ['sometimes', 'numeric', 'min:0', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'currency' => ['sometimes', 'string', 'regex:/^[A-Z]{3}$/'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'status' => ['sometimes', 'in:draft,published,unpublished'],
        ]);
    }
}
