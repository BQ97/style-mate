<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BasicRequest;

class UpdateCustomerStatusRequest extends BasicRequest
{
    /**
     * 校验顾客编号和目标账号状态。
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
