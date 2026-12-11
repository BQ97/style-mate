<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ServiceClaimIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\ServiceClaim;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Pagination\LengthAwarePaginator;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class ServiceClaimController extends Controller
{
    /**
     * 分页查询服务领取记录，并支持按关联编号筛选。
     *
     * @param  ServiceClaimIndexRequest  $request  分页参数及顾客、门店或服务记录筛选条件。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('service-claims', name: 'admin.service-claim.index')]
    public function index(ServiceClaimIndexRequest $request): array
    {
        $filters = $request->validated();
        $query = ServiceClaim::query()->with(['service:id,store_id,customer_name', 'customer:id,name,nickname']);

        foreach (['customer_id', 'service_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['store_id'])) {
            $query->whereHas('service', fn ($service) => $service->where('store_id', $filters['store_id']));
        }

        return [200, $query->orderByDesc('id')
            ->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (ServiceClaim $claim): array => [
                ...$claim->only(['id', 'service_id', 'customer_id', 'created_at']),
                'store_id' => $claim->service?->store_id,
                'customer' => $claim->customer?->only(['id', 'name', 'nickname']),
            ])];

    }

    /**
     * 查询服务领取记录及关联的服务和顾客摘要。
     *
     * @param  int  $claimId  要查询的服务领取记录编号。
     * @param  RouteParametersRequest  $request  已校验的路径参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{claim: array<string, mixed>, service: array<string, mixed>, customer: array<string, mixed>}}
     */
    #[Get('service-claims/{claimId}', name: 'admin.service-claim.show')]
    public function show(int $claimId, RouteParametersRequest $request): array
    {
        $claim = ServiceClaim::query()->with(['service.store:id,name', 'customer:id,name,nickname'])->find($claimId);

        return $claim === null ? [404, '领取记录不存在。'] : [200, [
            'claim' => $claim->only(['id', 'service_id', 'customer_id', 'created_at']),
            'service' => [
                ...$claim->service->only(['id', 'store_id', 'customer_name', 'created_at']),
                'store' => $claim->service->store?->only(['id', 'name']),
            ],
            'customer' => $claim->customer?->only(['id', 'name', 'nickname']),
        ]];
    }
}
