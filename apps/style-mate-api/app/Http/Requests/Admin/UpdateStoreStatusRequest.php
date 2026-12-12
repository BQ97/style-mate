<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class UpdateStoreStatusRequest extends BasicRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'status' => ['required', 'in:active,disabled'],
        ]);
    }
}
