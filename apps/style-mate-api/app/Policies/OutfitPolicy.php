<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Outfit;
use App\Support\CurrentStore;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Authenticatable;

class OutfitPolicy
{
    public function __construct(private CurrentStore $currentStore) {}

    public function view(Authenticatable $actor, Outfit $outfit): Response
    {
        if ($actor instanceof Customer && $outfit->customer_id === $actor->id) {
            return Response::allow();
        }

        if ($actor instanceof Employee && $outfit->store_id !== null && $this->currentStore->id($actor) === $outfit->store_id
            && ($outfit->status === 'saved' || $outfit->created_by_employee_id === $actor->id)) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function update(Authenticatable $actor, Outfit $outfit): Response
    {
        if (! $this->view($actor, $outfit)->allowed()) {
            return Response::denyAsNotFound();
        }

        if ($outfit->status === 'draft' && ($actor instanceof Customer || $outfit->created_by_employee_id === $actor->id)) {
            return Response::allow();
        }

        return Response::deny('只能修改本人创建的方案草稿。');
    }

    public function save(Authenticatable $actor, Outfit $outfit): Response
    {
        if (! $this->view($actor, $outfit)->allowed()) {
            return Response::denyAsNotFound();
        }

        if ($actor instanceof Customer || $outfit->created_by_employee_id === $actor->id) {
            return Response::allow();
        }

        return Response::deny('只能保存本人创建的方案草稿。');
    }

    public function delete(Authenticatable $actor, Outfit $outfit): Response
    {
        return $actor instanceof Customer && $outfit->customer_id === $actor->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
