<?php

namespace App\Models;

use Database\Factories\ServiceClaimFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['service_id', 'claim_link_id', 'customer_id', 'created_at'])]
class ServiceClaim extends Model
{
    public const UPDATED_AT = null;

    /** @use HasFactory<ServiceClaimFactory> */
    use HasFactory;

    /**
     * Get the service record claimed by the customer.
     *
     * @return BelongsTo<ServiceRecord, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(ServiceRecord::class, 'service_id');
    }

    /**
     * Get the one-time link used for this claim.
     *
     * @return BelongsTo<ServiceClaimLink, $this>
     */
    public function claimLink(): BelongsTo
    {
        return $this->belongsTo(ServiceClaimLink::class, 'claim_link_id');
    }

    /**
     * Get the customer who claimed the service.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get consumer-owned outfit copies associated with this claim.
     *
     * @return HasMany<Outfit, $this>
     */
    public function outfits(): HasMany
    {
        return $this->hasMany(Outfit::class, 'claim_id');
    }

    /**
     * Cast the claim timestamp.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
