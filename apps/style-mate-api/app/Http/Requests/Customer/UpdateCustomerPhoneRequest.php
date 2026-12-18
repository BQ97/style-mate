<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\BasicRequest;

class UpdateCustomerPhoneRequest extends BasicRequest
{
    /**
     * Validate the WeChat phone authorization code.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'phone_code' => ['required', 'string', 'max:512'],
        ];
    }
}
