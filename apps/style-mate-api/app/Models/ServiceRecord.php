<?php

namespace App\Models;

use Database\Factories\ServiceRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'store_id',
    'created_by_employee_id',
    'customer_name',
    'customer_phone',
    'needs',
])]
class ServiceRecord extends Model
{
    /** @use HasFactory<ServiceRecordFactory> */
    use HasFactory;

    /**
     * Get the store providing this service.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the employee who created this service record.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get claim links created for this service.
     *
     * @return HasMany<ServiceClaimLink, $this>
     */
    public function claimLinks(): HasMany
    {
        return $this->hasMany(ServiceClaimLink::class, 'service_id');
    }

    /**
     * Get the single claim allowed for this service.
     *
     * @return HasOne<ServiceClaim, $this>
     */
    public function claim(): HasOne
    {
        return $this->hasOne(ServiceClaim::class, 'service_id');
    }

    /**
     * Get outfit plans associated with this service.
     *
     * @return HasMany<Outfit, $this>
     */
    public function outfits(): HasMany
    {
        return $this->hasMany(Outfit::class, 'service_id');
    }
}
