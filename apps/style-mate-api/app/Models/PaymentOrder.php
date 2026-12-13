<?php

namespace App\Models;

use Database\Factories\PaymentOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['business_type', 'business_key', 'store_id', 'created_by_employee_id', 'amount', 'currency', 'status', 'idempotency_key', 'snapshot', 'paid_at'])]
class PaymentOrder extends Model
{
    /** @use HasFactory<PaymentOrderFactory> */
    use HasFactory;

    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'snapshot' => 'array',
            'paid_at' => 'datetime',
        ];
    }
}
