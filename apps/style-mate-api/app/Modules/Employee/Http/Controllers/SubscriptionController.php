<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Employee\SubscriptionOrderRequest;
use App\Http\Requests\Employee\SubscriptionPaymentRequest;
use App\Http\Requests\Shared\PaginatedRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\SubscriptionPlan;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\CurrentStore;
use App\Support\StoreMembershipService;
use App\Support\SubscriptionManager;

#[RouteGroup('employee')]
#[Middleware(['auth:sanctum', 'employee'])]
class SubscriptionController extends Controller
{
    /**
     * 查询当前门店员工订阅状态。
     *
     * @param  BasicRequest  $request  当前已认证员工请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{active: bool, plan: string|null, expires_at: string|null}}
     */
    #[Get('subscription', name: 'employee.subscription.show')]
    public function show(BasicRequest $request, CurrentStore $currentStore, SubscriptionManager $subscriptions): array
    {
        $storeId = $currentStore->id($request->user());

        return $storeId === null ? [403, '当前没有可用门店。'] : [200, $subscriptions->current($storeId)];
    }

    #[Get('subscription/plans', name: 'employee.subscription.plans')]
    public function plans(BasicRequest $request, CurrentStore $currentStore): array
    {
        if ($currentStore->id($request->user()) === null) {
            return [403, '当前没有可用门店。'];
        }

        return [200, SubscriptionPlan::query()->where('status', 'published')->whereNotNull('duration_days')
            ->orderBy('sort_order')->orderBy('id')->get()];
    }

    #[Get('subscription/orders', name: 'employee.subscription.orders')]
    public function orders(PaginatedRequest $request, CurrentStore $currentStore, SubscriptionManager $subscriptions): array
    {
        $storeId = $currentStore->id($request->user());
        $filters = $request->validated();

        return $storeId === null ? [403, '当前没有可用门店。']
            : [200, $subscriptions->orders($storeId, $filters['per_page'], $filters['current_page'] ?? 1)];
    }

    #[Get('subscription/orders/{orderId}', name: 'employee.subscription.order')]
    public function showOrder(int $orderId, RouteParametersRequest $request, CurrentStore $currentStore, SubscriptionManager $subscriptions): array
    {
        $storeId = $currentStore->id($request->user());

        return $storeId === null ? [403, '当前没有可用门店。'] : $subscriptions->findOrder($storeId, $orderId);
    }

    #[Post('subscription/orders', name: 'employee.subscription.order-create')]
    public function createOrder(SubscriptionOrderRequest $request, StoreMembershipService $memberships, SubscriptionManager $subscriptions): array
    {
        $manager = $memberships->managerMembership($request->user());

        if ($manager === null) {
            return [403, '仅当前门店店长可购买订阅。'];
        }

        $input = $request->validated();

        return $subscriptions->createOrder($request->user(), $manager->store_id, $input['plan_id'], $input['idempotency_key']);
    }

    #[Post('subscription/orders/{orderId}/simulate-payment', name: 'employee.subscription.order-pay')]
    public function payOrder(int $orderId, SubscriptionPaymentRequest $request, StoreMembershipService $memberships, SubscriptionManager $subscriptions): array
    {
        $manager = $memberships->managerMembership($request->user());

        return $manager === null ? [403, '仅当前门店店长可购买订阅。']
            : $subscriptions->pay($manager->store_id, $orderId, $request->validated('simulate_success'));
    }

    /**
     * 演示店长发起的模拟订阅操作，不触发真实支付。
     *
     * @param  BasicRequest  $request  当前已认证员工请求；此接口仅供演示环境使用。
     * @return array{0: int, 1: string}|array{0: int, 1: array{active: bool, plan: string, expires_at: string}}
     */
    #[Post('subscription/demo-activate', name: 'employee.subscription.demo-activate')]
    public function demoActivate(BasicRequest $request): array
    {
        return [410, '请使用订阅订单和模拟支付接口。'];
    }
}
