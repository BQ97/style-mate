<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class CreateStoreRequest extends BasicRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'created_by_employee_id' => ['prohibited'],
            'created_by_manager_id' => ['prohibited'],
            'manager_employee_id' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
