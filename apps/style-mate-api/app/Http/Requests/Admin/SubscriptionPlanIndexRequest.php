<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Shared\PaginatedRequest;

class SubscriptionPlanIndexRequest extends PaginatedRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'status' => ['sometimes', 'in:draft,published,unpublished'],
        ]);
    }
}
