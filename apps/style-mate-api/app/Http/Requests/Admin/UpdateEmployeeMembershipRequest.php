<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class UpdateEmployeeMembershipRequest extends BasicRequest
{
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'store_id' => ['present', 'nullable', 'integer', 'min:1'],
            'name' => ['required_with:store_id', 'string', 'max:100'],
        ]);
    }
}
