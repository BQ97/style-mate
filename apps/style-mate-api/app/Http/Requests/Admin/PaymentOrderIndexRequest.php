<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Shared\PaginatedRequest;

class PaymentOrderIndexRequest extends PaginatedRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'order_id' => ['sometimes', 'integer', 'min:1'],
            'store_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'in:pending,paid,failed'],
        ]);
    }
}
