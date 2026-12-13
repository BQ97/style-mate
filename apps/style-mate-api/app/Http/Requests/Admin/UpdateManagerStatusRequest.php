<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class UpdateManagerStatusRequest extends BasicRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'status' => ['required', 'in:active,disabled'],
        ]);
    }
}
