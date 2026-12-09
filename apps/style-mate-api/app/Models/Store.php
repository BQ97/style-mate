<?php

namespace App\Models;

use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'created_by_employee_id'])]
class Store extends Model
{
    /** @use HasFactory<StoreFactory> */
    use HasFactory;

    /**
     * Get the employee who created this store.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get store membership records.
     *
     * @return HasMany<StoreMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(StoreMembership::class);
    }

    /**
     * Get invitations issued for this store.
     *
     * @return HasMany<StoreInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(StoreInvitation::class);
    }

    /**
     * Get garments owned by this store.
     *
     * @return HasMany<Garment, $this>
     */
    public function garments(): HasMany
    {
        return $this->hasMany(Garment::class);
    }

    /**
     * Get service records owned by this store.
     *
     * @return HasMany<ServiceRecord, $this>
     */
    public function serviceRecords(): HasMany
    {
        return $this->hasMany(ServiceRecord::class);
    }

    /**
     * Get outfit plans owned by this store.
     *
     * @return HasMany<Outfit, $this>
     */
    public function outfits(): HasMany
    {
        return $this->hasMany(Outfit::class);
    }
}
