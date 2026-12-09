<?php

namespace App\Models;

use Database\Factories\OutfitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'store_id',
    'customer_id',
    'created_by_employee_id',
    'created_by_customer_id',
    'service_id',
    'status',
    'title',
    'conditions',
    'description',
    'claim_id',
])]
class Outfit extends Model
{
    /** @use HasFactory<OutfitFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the store that owns this outfit, if it is an employee-created plan.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the customer who owns this personal copy, if any.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the employee who created this store outfit.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get the customer who created this personal outfit.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function createdByCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'created_by_customer_id');
    }

    /**
     * Get the store service associated with this outfit.
     *
     * @return BelongsTo<ServiceRecord, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(ServiceRecord::class, 'service_id');
    }

    /**
     * Get the claim that produced this personal copy.
     *
     * @return BelongsTo<ServiceClaim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(ServiceClaim::class, 'claim_id');
    }

    /**
     * Get the ordered garment snapshots in this outfit.
     *
     * @return HasMany<OutfitItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OutfitItem::class)->orderBy('position');
    }

    /**
     * Cast conditions and deletion time.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'deleted_at' => 'datetime',
        ];
    }
}
