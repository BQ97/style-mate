<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;
use Illuminate\Validation\Validator;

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
            'manager_name' => ['sometimes', 'nullable', 'string', 'max:100', 'required_with:manager_mobile'],
            'manager_mobile' => ['sometimes', 'nullable', 'string', 'regex:/^\+?[0-9]{7,20}$/', 'required_with:manager_name'],
            'created_by_employee_id' => ['prohibited'],
            'created_by_manager_id' => ['prohibited'],
            'manager_employee_id' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }

    /**
     * @return array<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $name = $this->input('manager_name');
                $mobile = $this->input('manager_mobile');
                if (($name !== null) !== ($mobile !== null)) {
                    $validator->errors()->add('manager_mobile', '店长姓名和手机号必须同时填写。');
                }
            },
        ];
    }
}
