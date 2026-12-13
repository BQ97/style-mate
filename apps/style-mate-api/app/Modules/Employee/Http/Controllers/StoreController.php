<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Models\ServiceRecord;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;
use App\Support\CurrentStore;
use App\Support\SubscriptionManager;

#[RouteGroup('employee')]
#[Middleware(['auth:sanctum', 'employee'])]
class StoreController extends Controller
{
    /**
     * 查询当前员工工作台及当前门店摘要。
     *
     * @param  BasicRequest  $request  当前已认证员工请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{store: array<string, mixed>|null, membership: array<string, mixed>|null}}
     */
    #[Get('store/workspace', name: 'employee.store.workspace')]
    public function workspace(BasicRequest $request, CurrentStore $currentStore, SubscriptionManager $subscriptions): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [200, [
                'store' => null,
                'membership' => null,
                'service_count' => 0,
                'subscription' => null,
            ]];
        }

        $store = Store::query()->findOrFail($storeId);
        $membership = StoreMembership::query()->where('store_id', $storeId)
            ->where('employee_id', $employee->id)->where('status', 'active')->firstOrFail();

        return [200, [
            'store' => $store->only(['id', 'name', 'status']),
            'membership' => [
                ...$membership->only(['id', 'store_id', 'name', 'status']),
                'role' => $store->manager_employee_id === $employee->id ? 'store_manager' : 'employee',
            ],
            'service_count' => ServiceRecord::query()->where('store_id', $storeId)->count(),
            'subscription' => $subscriptions->current($storeId),
        ]];
    }
}
