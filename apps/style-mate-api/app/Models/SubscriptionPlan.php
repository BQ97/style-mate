<?php

namespace App\Models;

use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'description', 'duration_label', 'benefits', 'display_price', 'currency', 'sort_order', 'status', 'published_at'])]
class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'benefits' => 'array',
            'display_price' => 'decimal:2',
            'sort_order' => 'integer',
            'published_at' => 'datetime',
        ];
    }
}
