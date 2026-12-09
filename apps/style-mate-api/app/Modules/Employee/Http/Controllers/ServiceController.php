<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\CreateClaimLinkRequest;
use App\Http\Requests\Employee\ServiceIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('employee')]
#[Middleware('auth:sanctum')]
class ServiceController extends Controller
{
    /**
     * 查询当前门店服务记录。
     *
     * @param  ServiceIndexRequest  $request  分页和服务记录筛选参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('services', name: 'employee.service.index')]
    public function index(ServiceIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验门店成员关系并分页查询当前门店服务记录。
        return $this->notImplemented();
    }

    /**
     * 查询当前门店服务记录及关联方案。
     *
     * @param  int  $serviceId  要查询的服务记录编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{service: array<string, mixed>, claim_links: list<array<string, mixed>>}}
     */
    #[Get('services/{serviceId}', name: 'employee.service.show')]
    public function show(int $serviceId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验服务记录属于当前门店后返回记录和方案摘要。
        return $this->notImplemented();
    }

    /**
     * 为未领取的服务记录创建顾客领取入口。
     *
     * @param  int  $serviceId  要创建领取入口的服务记录编号。
     * @param  CreateClaimLinkRequest  $request  领取入口的有效期。
     * @return array{0: int, 1: string}|array{0: int, 1: array{link_id: int, token: string, expires_at: string, url: string}}
     */
    #[Post('services/{serviceId}/claim-links', name: 'employee.service.create-claim-link')]
    public function createClaimLink(int $serviceId, CreateClaimLinkRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验员工权限、服务状态和有效期，生成随机凭证并只保存摘要。
        return $this->notImplemented();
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
    public function revokeClaimLink(int $serviceId, int $linkId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验服务及入口归属，撤销仍有效且未领取的入口。
        return $this->notImplemented();
    }
}
