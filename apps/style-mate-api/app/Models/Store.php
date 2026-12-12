<?php

namespace App\Models;

use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read Employee|null $createdByEmployee
 * @property-read Collection<int, Garment> $garments
 * @property-read int|null $garments_count
 * @property-read Collection<int, StoreInvitation> $invitations
 * @property-read int|null $invitations_count
 * @property-read Collection<int, StoreMembership> $memberships
 * @property-read int|null $memberships_count
 * @property-read Collection<int, Outfit> $outfits
 * @property-read int|null $outfits_count
 * @property-read Collection<int, ServiceRecord> $serviceRecords
 * @property-read int|null $service_records_count
 *
 * @method static \Database\Factories\StoreFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Store newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Store newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Store query()
 *
 * @mixin \Eloquent
 */
#[Fillable(['name', 'created_by_employee_id', 'created_by_manager_id', 'manager_employee_id'])]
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
     * @return BelongsTo<Manager, $this>
     */
    public function createdByManager(): BelongsTo
    {
        return $this->belongsTo(Manager::class, 'created_by_manager_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function managerEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_employee_id');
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
