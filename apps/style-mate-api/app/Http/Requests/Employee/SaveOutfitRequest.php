<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class SaveOutfitRequest extends BasicRequest
{
    /**
     * Validate optional customer details and needs when saving an outfit as a service.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'customer_name' => ['nullable', 'string', 'max:100'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'needs' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /**
     * Keep customer identity optional for anonymous in-store service.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'customer_name.max' => '顾客姓名不能超过 100 个字符。',
            'customer_phone.max' => '顾客手机号不能超过 32 个字符。',
            'needs.max' => '顾客需求不能超过 5000 个字符。',
        ];
    }
}
