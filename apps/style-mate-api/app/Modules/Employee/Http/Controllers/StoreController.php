<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;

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
    public function workspace(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验有效门店成员关系并汇总门店、服务和订阅状态。
        return $this->notImplemented();
    }
}
