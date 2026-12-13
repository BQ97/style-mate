<?php

namespace App\Models;

use Database\Factories\StoreSubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $store_id
 * @property int $subscription_plan_id
 * @property array<array-key, mixed> $plan_snapshot
 * @property Carbon $started_at
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SubscriptionPlan $plan
 * @property-read Store $store
 *
 * @method static \Database\Factories\StoreSubscriptionFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription whereExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription wherePlanSnapshot($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription whereStoreId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription whereSubscriptionPlanId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreSubscription whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['store_id', 'subscription_plan_id', 'plan_snapshot', 'started_at', 'expires_at'])]
class StoreSubscription extends Model
{
    /** @use HasFactory<StoreSubscriptionFactory> */
    use HasFactory;

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    protected function casts(): array
    {
        return [
            'plan_snapshot' => 'array',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
