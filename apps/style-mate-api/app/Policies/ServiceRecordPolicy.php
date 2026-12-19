<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\ServiceRecord;
use App\Support\CurrentStore;
use Illuminate\Auth\Access\Response;

class ServiceRecordPolicy
{
    public function __construct(private CurrentStore $currentStore) {}

    public function view(Employee $employee, ServiceRecord $service): Response
    {
        return $service->created_by_employee_id === $employee->id
            && $this->currentStore->id($employee) === $service->store_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function manageClaimLinks(Employee $employee, ServiceRecord $service): Response
    {
        return $this->view($employee, $service);
    }
}
