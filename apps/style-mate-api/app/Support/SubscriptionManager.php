<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\PaymentOrder;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPlan;
use DomainException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class SubscriptionManager
{
    public function __construct(public PaymentOrderService $payments) {}

    /**
     * @return array<string, mixed>
     */
    public function current(int $storeId): array
    {
        $subscription = StoreSubscription::query()->where('store_id', $storeId)->first();
        $pendingOrder = PaymentOrder::query()->where('business_type', 'subscription')->where('store_id', $storeId)
            ->whereIn('status', ['pending', 'failed'])->latest('id')->first();

        if ($subscription === null) {
            return [
                'status' => $pendingOrder?->status === 'pending' ? 'pending_payment' : 'none',
                'active' => false,
                'plan' => null,
                'started_at' => null,
                'expires_at' => null,
                'pending_order' => $pendingOrder?->only(['id', 'status']),
            ];
        }

        $status = $subscription->expires_at->isPast() ? 'expired' : 'active';

        return [
            'status' => $status,
            'active' => $status === 'active',
            'plan' => $subscription->plan_snapshot,
            'started_at' => $subscription->started_at->toISOString(),
            'expires_at' => $subscription->expires_at->toISOString(),
            'pending_order' => $pendingOrder?->only(['id', 'status']),
        ];
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function createOrder(Employee $employee, int $storeId, int $planId, string $idempotencyKey): array
    {
        return DB::transaction(function () use ($employee, $storeId, $planId, $idempotencyKey): array {
            Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();
            $plan = SubscriptionPlan::query()->whereKey($planId)->where('status', 'published')->first();

            if ($plan === null || $plan->duration_days === null) {
                return [422, '套餐不可购买。'];
            }

            $subscription = StoreSubscription::query()->where('store_id', $storeId)->first();

            if ($subscription !== null && ! $subscription->expires_at->isPast()
                && $subscription->subscription_plan_id !== $plan->id) {
                return [422, '当前阶段不支持更换套餐。'];
            }

            $openOrder = PaymentOrder::query()->where('business_type', 'subscription')->where('store_id', $storeId)
                ->whereIn('status', ['pending', 'failed'])->first();

            if ($openOrder !== null && $openOrder->idempotency_key !== $idempotencyKey) {
                return [409, '当前门店有待完成的订阅订单。'];
            }

            $snapshot = [
                'plan_id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'duration_label' => $plan->duration_label,
                'duration_days' => $plan->duration_days,
                'benefits' => $plan->benefits,
                'display_price' => $plan->display_price,
                'currency' => $plan->currency,
            ];

            try {
                $order = $this->payments->create([
                    'business_type' => 'subscription',
                    'business_key' => "store:{$storeId}:{$idempotencyKey}",
                    'store_id' => $storeId,
                    'created_by_employee_id' => $employee->id,
                    'amount' => $plan->display_price,
                    'currency' => $plan->currency,
                    'snapshot' => $snapshot,
                    'idempotency_key' => $idempotencyKey,
                ]);
            } catch (DomainException) {
                return [409, '幂等键已用于其他订单。'];
            }

            return [200, $this->presentOrder($order)];
        });
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function pay(int $storeId, int $orderId, bool $succeed): array
    {
        $order = PaymentOrder::query()->whereKey($orderId)->where('business_type', 'subscription')
            ->where('store_id', $storeId)->first();

        if ($order === null) {
            return [404, '订阅订单不存在。'];
        }

        try {
            $paid = $this->payments->simulate($order->id, $succeed, function (PaymentOrder $paidOrder) use ($storeId): void {
                $snapshot = $paidOrder->snapshot;
                $subscription = StoreSubscription::query()->where('store_id', $storeId)->lockForUpdate()->first();
                $now = now();

                if ($subscription !== null && $subscription->expires_at->greaterThan($now)) {
                    if ($subscription->subscription_plan_id !== $snapshot['plan_id']) {
                        throw new DomainException('当前阶段不支持更换套餐。');
                    }

                    $startsAt = $subscription->expires_at;
                } else {
                    $startsAt = $now;
                }

                $expiresAt = $startsAt->copy()->addDays((int) $snapshot['duration_days']);

                StoreSubscription::query()->updateOrCreate(['store_id' => $storeId], [
                    'subscription_plan_id' => $snapshot['plan_id'],
                    'plan_snapshot' => $snapshot,
                    'started_at' => $subscription !== null && $subscription->expires_at->greaterThan($now)
                        ? $subscription->started_at : $now,
                    'expires_at' => $expiresAt,
                ]);
            });
        } catch (DomainException $exception) {
            return [409, $exception->getMessage()];
        }

        return [200, $this->presentOrder($paid)];
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function findOrder(int $storeId, int $orderId): array
    {
        $order = PaymentOrder::query()->whereKey($orderId)->where('business_type', 'subscription')
            ->where('store_id', $storeId)->first();

        return $order === null ? [404, '订阅订单不存在。'] : [200, $this->presentOrder($order)];
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function orders(int $storeId, int $perPage, int $page): LengthAwarePaginator
    {
        return PaymentOrder::query()->where('business_type', 'subscription')->where('store_id', $storeId)
            ->orderByDesc('id')->paginate(perPage: $perPage, page: $page)
            ->through(fn (PaymentOrder $order): array => $this->presentOrder($order));
    }

    /**
     * @return array<string, mixed>
     */
    private function presentOrder(PaymentOrder $order): array
    {
        return [
            ...$order->only(['id', 'status', 'amount', 'currency', 'created_at']),
            'plan' => $order->snapshot,
            'paid_at' => $order->paid_at?->toISOString(),
            'is_simulated' => true,
        ];
    }
}
