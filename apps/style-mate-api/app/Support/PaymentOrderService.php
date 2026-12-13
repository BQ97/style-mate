<?php

namespace App\Support;

use App\Models\PaymentOrder;
use App\Models\Store;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PaymentOrderService
{
    public function __construct(public PaymentGateway $gateway) {}

    /**
     * @param  array{business_type: string, business_key: string, store_id: int, created_by_employee_id: int, amount: string, currency: string, snapshot: array<string, mixed>, idempotency_key: string}  $attributes
     */
    public function create(array $attributes): PaymentOrder
    {
        $this->validateAttributes($attributes);

        return DB::transaction(function () use ($attributes): PaymentOrder {
            Store::query()->whereKey($attributes['store_id'])->lockForUpdate()->firstOrFail();

            $existing = PaymentOrder::query()
                ->where('business_type', $attributes['business_type'])
                ->where('store_id', $attributes['store_id'])
                ->where('business_key', $attributes['business_key'])
                ->first();

            if ($existing !== null) {
                $this->assertSameOrder($existing, $attributes);

                return $existing;
            }

            if (PaymentOrder::query()->where('store_id', $attributes['store_id'])
                ->where('idempotency_key', $attributes['idempotency_key'])->exists()) {
                throw new DomainException('幂等键已用于其他订单。');
            }

            return PaymentOrder::query()->create([
                'business_type' => $attributes['business_type'],
                'business_key' => $attributes['business_key'],
                'store_id' => $attributes['store_id'],
                'created_by_employee_id' => $attributes['created_by_employee_id'],
                'amount' => $attributes['amount'],
                'currency' => $attributes['currency'],
                'snapshot' => $attributes['snapshot'],
                'idempotency_key' => $attributes['idempotency_key'],
                'status' => 'pending',
            ]);
        });
    }

    public function simulate(int $orderId, bool $succeed, Closure $onPaid): PaymentOrder
    {
        $order = PaymentOrder::query()->findOrFail($orderId);

        if ($order->status === 'paid') {
            return $order;
        }

        $result = $this->gateway->pay($order, ['simulate_success' => $succeed]);

        return $this->settle($orderId, $result, $onPaid);
    }

    public function settle(int $orderId, PaymentResult $result, Closure $onPaid): PaymentOrder
    {
        if ($result->provider === '' || ($result->succeeded && $result->providerReference === null)) {
            throw new InvalidArgumentException('支付结果无效。');
        }

        return DB::transaction(function () use ($orderId, $result, $onPaid): PaymentOrder {
            $order = PaymentOrder::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

            if ($order->status === 'paid') {
                return $order;
            }

            $order->attempts()->create([
                'attempt_number' => ((int) $order->attempts()->max('attempt_number')) + 1,
                'provider' => $result->provider,
                'status' => $result->succeeded ? 'succeeded' : 'failed',
                'provider_reference' => $result->providerReference,
                'error_code' => $result->errorCode,
            ]);

            if ($result->succeeded) {
                $order->update(['status' => 'paid', 'paid_at' => now()]);
                $onPaid($order);
            } else {
                $order->update(['status' => 'failed']);
            }

            return $order->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function validateAttributes(array $attributes): void
    {
        if (($attributes['business_type'] ?? null) !== 'subscription'
            || ! is_string($attributes['business_key'] ?? null)
            || ($attributes['business_key'] ?? '') === ''
            || strlen($attributes['business_key']) > 128
            || ! is_string($attributes['idempotency_key'] ?? null)
            || ($attributes['idempotency_key'] ?? '') === ''
            || strlen($attributes['idempotency_key']) > 128
            || ! is_string($attributes['amount'] ?? null)
            || preg_match('/^\d{1,10}\.\d{2}$/', $attributes['amount']) !== 1
            || ! is_string($attributes['currency'] ?? null)
            || preg_match('/^[A-Z]{3}$/', $attributes['currency']) !== 1
            || ! is_array($attributes['snapshot'] ?? null)
            || ! is_int($attributes['store_id'] ?? null)
            || $attributes['store_id'] < 1
            || ! is_int($attributes['created_by_employee_id'] ?? null)
            || $attributes['created_by_employee_id'] < 1) {
            throw new InvalidArgumentException('支付订单参数无效。');
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function assertSameOrder(PaymentOrder $order, array $attributes): void
    {
        if ($order->amount !== $attributes['amount']
            || $order->currency !== $attributes['currency']
            || $order->store_id !== ($attributes['store_id'] ?? null)
            || $order->created_by_employee_id !== ($attributes['created_by_employee_id'] ?? null)
            || $order->snapshot != $attributes['snapshot']) {
            throw new DomainException('业务订单已存在且内容不同。');
        }
    }
}
