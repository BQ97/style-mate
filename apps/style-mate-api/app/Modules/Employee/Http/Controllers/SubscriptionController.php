<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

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
    public function show(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验当前门店成员关系并返回模拟订阅状态和可用权益。
        return $this->notImplemented();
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
        $param = $request->validated();

        // TODO: 校验店长权限和演示环境，仅更新模拟订阅状态。
        return $this->notImplemented();
    }
}
