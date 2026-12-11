<?php

namespace App\Policies;

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Manager;
use App\Support\CurrentStore;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Authenticatable;

class AiTaskPolicy
{
    public function __construct(private CurrentStore $currentStore) {}

    public function view(Authenticatable $actor, AiTask $task): Response
    {
        if ($actor instanceof Manager && $actor->status === 'active') {
            return Response::allow();
        }

        if ($actor instanceof Customer && $task->created_by_customer_id === $actor->id && $task->store_id === null) {
            return Response::allow();
        }

        if ($actor instanceof Employee && $task->created_by_employee_id === $actor->id && $task->store_id !== null
            && $this->currentStore->id($actor) === $task->store_id) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function delete(Authenticatable $actor, AiTask $task): Response
    {
        return $task->task_type === 'try_on' && $this->view($actor, $task)->allowed()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
