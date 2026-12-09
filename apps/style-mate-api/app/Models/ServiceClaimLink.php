<?php

namespace App\Models;

use Database\Factories\ServiceClaimLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\ServiceClaim> $claims
 * @property-read int|null $claims_count
 * @property-read \App\Models\Employee|null $createdByEmployee
 * @property-read \App\Models\ServiceRecord|null $service
 * @method static \Database\Factories\ServiceClaimLinkFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink query()
 * @mixin \Eloquent
 */
#[Fillable([
    'service_id',
    'created_by_employee_id',
    'token_hash',
    'expires_at',
    'revoked_at',
    'created_at',
])]
#[Hidden(['token_hash'])]
class ServiceClaimLink extends Model
{
    public const UPDATED_AT = null;

    /** @use HasFactory<ServiceClaimLinkFactory> */
    use HasFactory;

    /**
     * Get the service record associated with this link.
     *
     * @return BelongsTo<ServiceRecord, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(ServiceRecord::class, 'service_id');
    }

    /**
     * Get the employee who created this link.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get the claims made through this link.
     *
     * @return HasMany<ServiceClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(ServiceClaim::class, 'claim_link_id');
    }

    /**
     * Cast invitation expiry and revocation timestamps.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
