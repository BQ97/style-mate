<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class CreateStoreRequest extends BasicRequest
{
    /**
     * Validate the store bootstrap name.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:200']];
    }
}
