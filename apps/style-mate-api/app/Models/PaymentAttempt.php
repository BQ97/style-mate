<?php

namespace App\Models;

use Database\Factories\PaymentAttemptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $payment_order_id
 * @property int $attempt_number
 * @property string $provider
 * @property string $status
 * @property string|null $provider_reference
 * @property string|null $error_code
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentOrder $order
 *
 * @method static \Database\Factories\PaymentAttemptFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt whereAttemptNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt whereErrorCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt wherePaymentOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt whereProvider($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt whereProviderReference($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentAttempt whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['payment_order_id', 'attempt_number', 'provider', 'status', 'provider_reference', 'error_code'])]
class PaymentAttempt extends Model
{
    /** @use HasFactory<PaymentAttemptFactory> */
    use HasFactory;

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }
}
