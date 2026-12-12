<?php

namespace App\Support;

use App\Models\Employee;

class CurrentStore
{
    public function id(Employee $employee): ?int
    {
        $storeId = $employee->memberships()->where('status', 'active')
            ->whereHas('store', fn ($query) => $query->where('status', 'active'))
            ->value('store_id');

        return $storeId === null ? null : (int) $storeId;
    }
}
