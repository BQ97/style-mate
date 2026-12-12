<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\ServiceClaim;

class StoreProductAccess
{
    /**
     * @return list<int>
     */
    public function storeIds(Customer $customer): array
    {
        return ServiceClaim::query()->where('customer_id', $customer->id)
            ->join('service_records', 'service_records.id', '=', 'service_claims.service_id')
            ->join('stores', 'stores.id', '=', 'service_records.store_id')
            ->where('stores.status', 'active')
            ->distinct()->pluck('service_records.store_id')->map(fn ($id): int => (int) $id)->all();
    }
}
