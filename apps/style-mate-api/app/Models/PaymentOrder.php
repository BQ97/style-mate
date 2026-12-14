<?php

namespace App\Models;

use Database\Factories\PaymentOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $business_type
 * @property string $business_key
 * @property int $store_id
 * @property int $created_by_employee_id
 * @property numeric $amount
 * @property string $currency
 * @property string $status
 * @property string $idempotency_key
 * @property array<array-key, mixed> $snapshot
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, PaymentAttempt> $attempts
 * @property-read int|null $attempts_count
 *
 * @method static \Database\Factories\PaymentOrderFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereBusinessKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereBusinessType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereCreatedByEmployeeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereCurrency($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereIdempotencyKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder wherePaidAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereSnapshot($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereStoreId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentOrder whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['business_type', 'business_key', 'store_id', 'created_by_employee_id', 'amount', 'currency', 'status', 'idempotency_key', 'snapshot', 'paid_at'])]
class PaymentOrder extends Model
{
    /** @use HasFactory<PaymentOrderFactory> */
    use HasFactory;

    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    public function latestAttempt(): HasOne
    {
        return $this->hasOne(PaymentAttempt::class)->latestOfMany();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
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
