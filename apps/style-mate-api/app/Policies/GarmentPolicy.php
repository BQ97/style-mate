<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Support\CurrentStore;
use App\Support\StoreProductAccess;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Authenticatable;

class GarmentPolicy
{
    public function __construct(private CurrentStore $currentStore, private StoreProductAccess $storeProducts) {}

    public function view(Authenticatable $actor, Garment $garment): Response
    {
        if ($actor instanceof Employee && $garment->store_id !== null && $this->currentStore->id($actor) === $garment->store_id) {
            return Response::allow();
        }

        if ($actor instanceof Customer && ($garment->customer_id === $actor->id || (
            $garment->source === 'store_product' && $garment->sale_status === 'available'
            && in_array($garment->store_id, $this->storeProducts->storeIds($actor), true)
        ))) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function update(Authenticatable $actor, Garment $garment): Response
    {
        if ($actor instanceof Customer && $garment->customer_id === $actor->id) {
            return Response::allow();
        }

        if ($actor instanceof Employee && $garment->store_id !== null && $this->currentStore->id($actor) === $garment->store_id) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function delete(Authenticatable $actor, Garment $garment): Response
    {
        return $this->update($actor, $garment);
    }
}
