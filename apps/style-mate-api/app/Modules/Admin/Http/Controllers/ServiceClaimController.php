<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ServiceClaimIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class ServiceClaimController extends Controller
{
    /**
     * 分页查询服务领取记录，并支持按关联编号筛选。
     *
     * @param  ServiceClaimIndexRequest  $request  分页参数及顾客、门店或服务记录筛选条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('service-claims', name: 'admin.service-claim.index')]
    public function index(ServiceClaimIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 分页查询领取记录并附带服务、门店和顾客摘要。
        return $this->notImplemented();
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
        $param = $request->validated();

        // TODO: 返回领取详情，不暴露领取入口凭证内容。
        return $this->notImplemented();
    }
}
