<?php

namespace App\Models;

use Database\Factories\ServiceClaimFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id 服务领取记录唯一标识
 * @property int $service_id 被领取的服务记录 ID；每项服务最多领取一次
 * @property int $claim_link_id 本次领取使用的入口 ID
 * @property int $customer_id 领取服务的消费者账号 ID
 * @property Carbon $created_at 领取时间
 * @property-read ServiceClaimLink $claimLink
 * @property-read Customer $customer
 * @property-read Collection<int, Outfit> $outfits
 * @property-read int|null $outfits_count
 * @property-read ServiceRecord $service
 *
 * @method static \Database\Factories\ServiceClaimFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaim newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaim newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaim query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaim whereClaimLinkId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaim whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaim whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaim whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaim whereServiceId($value)
 *
 * @mixin \Eloquent
 */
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
