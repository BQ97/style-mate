<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\BasicRequest;

class ApplyMembershipRequest extends BasicRequest
{
    /**
     * Validate the selected store and the name recorded for the membership application.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'name' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * Explain membership application validation failures.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'store_id.required' => '请选择要申请加入的门店。',
            'store_id.integer' => '门店编号必须是整数。',
            'store_id.exists' => '所选门店不存在。',
            'name.required' => '申请加入时请填写姓名。',
            'name.max' => '姓名不能超过 100 个字符。',
        ];
    }
}
