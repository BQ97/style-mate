<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\CreateClaimLinkRequest;
use App\Http\Requests\Employee\ServiceIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\ServiceRecord;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\CurrentStore;
use App\Support\ServiceClaimService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

#[RouteGroup('employee')]
#[Middleware(['auth:sanctum', 'employee'])]
class ServiceController extends Controller
{
    /**
     * 查询当前员工创建的服务记录。
     *
     * @param  ServiceIndexRequest  $request  分页和服务记录筛选参数。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('services', name: 'employee.service.index')]
    public function index(ServiceIndexRequest $request, CurrentStore $currentStore, ServiceClaimService $claims): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        return $storeId === null ? [403, '当前没有可用门店。']
            : [200, $claims->page($storeId, $employee->id, $request->validated())];
    }

    /**
     * 查询当前员工创建的服务记录及关联方案。
     *
     * @param  int  $serviceId  要查询的服务记录编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{service: array<string, mixed>, claim_links: list<array<string, mixed>>}}
     */
    #[Get('services/{serviceId}', name: 'employee.service.show')]
    public function show(int $serviceId, RouteParametersRequest $request, CurrentStore $currentStore, ServiceClaimService $claims): array
    {
        $storeId = $currentStore->id($request->user());

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $service = ServiceRecord::query()
            ->where('store_id', $storeId)
            ->where('created_by_employee_id', $request->user()->id)
            ->find($serviceId);

        if ($service !== null) {
            Gate::authorize('view', $service);
        }

        return $service === null ? [404, '服务记录不存在。'] : [200, $claims->detail($service)];
    }

    /**
     * 为未领取的服务记录创建顾客领取入口。
     *
     * @param  int  $serviceId  要创建领取入口的服务记录编号。
     * @param  CreateClaimLinkRequest  $request  领取入口的有效期。
     * @return array{0: int, 1: string}|array{0: int, 1: array{link_id: int, token: string, expires_at: string, url: string}}
     */
    #[Post('services/{serviceId}/claim-links', name: 'employee.service.create-claim-link')]
    public function createClaimLink(int $serviceId, CreateClaimLinkRequest $request, CurrentStore $currentStore, ServiceClaimService $claims): array
    {
        $storeId = $currentStore->id($request->user());

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $service = ServiceRecord::query()
            ->where('store_id', $storeId)
            ->where('created_by_employee_id', $request->user()->id)
            ->find($serviceId);

        if ($service !== null) {
            Gate::authorize('manageClaimLinks', $service);
        }

        return $service === null ? [404, '服务记录不存在。']
            : $claims->createLink($service, $request->user(), $request->validated('expires_at'));
    }

    /**
     * 撤销尚未领取的服务领取入口。
     *
     * @param  int  $serviceId  领取入口所属服务记录编号。
     * @param  int  $linkId  要撤销的领取入口编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{link_id: int, revoked: bool}}
     */
    #[Delete('services/{serviceId}/claim-links/{linkId}', name: 'employee.service.revoke-claim-link')]
    public function revokeClaimLink(int $serviceId, int $linkId, RouteParametersRequest $request, CurrentStore $currentStore, ServiceClaimService $claims): array
    {
        $storeId = $currentStore->id($request->user());

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $service = ServiceRecord::query()
            ->where('store_id', $storeId)
            ->where('created_by_employee_id', $request->user()->id)
            ->find($serviceId);

        if ($service !== null) {
            Gate::authorize('manageClaimLinks', $service);
        }

        return $service === null ? [404, '服务记录不存在。'] : $claims->revoke($service, $linkId);
    }
}
