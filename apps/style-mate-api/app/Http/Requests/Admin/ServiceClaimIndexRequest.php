<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Shared\PaginatedRequest;

class ServiceClaimIndexRequest extends PaginatedRequest
{
    /**
     * 校验分页参数和可选的服务领取关联筛选条件。
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'customer_id' => ['sometimes', 'integer', 'min:1'],
            'store_id' => ['sometimes', 'integer', 'min:1'],
            'service_id' => ['sometimes', 'integer', 'min:1'],
        ]);
    }
}
