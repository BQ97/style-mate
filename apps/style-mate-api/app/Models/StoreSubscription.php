<?php

namespace App\Models;

use Database\Factories\StoreSubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
