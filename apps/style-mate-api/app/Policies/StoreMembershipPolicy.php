<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\StoreMembership;

class StoreMembershipPolicy
{
    public function manage(Employee $employee, StoreMembership $membership): bool
    {
        return $employee->role === 'store_manager'
            && $membership->employee_id === $employee->id
            && $membership->status === 'active'
            && $membership->store?->status === 'active'
            && $membership->store?->manager_employee_id === $employee->id;
    }
}
