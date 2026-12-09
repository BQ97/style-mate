<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class DashboardController extends Controller
{
    /**
     * 返回管理员工作台所需的汇总数量。
     *
     * @param  BasicRequest  $request  当前已认证管理员的请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{stores: int, employees: int, customers: int, service_claims: int, ai_tasks: array<string, int>}}
     */
    #[Get('dashboard/overview', name: 'admin.dashboard.overview')]
    public function overview(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 汇总门店、员工、顾客、服务领取和 AI 任务数量。
        return $this->notImplemented();
    }
}
