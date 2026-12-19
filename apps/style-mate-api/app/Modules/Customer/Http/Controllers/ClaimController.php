<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\ClaimRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\ServiceClaimService;

#[RouteGroup('customer')]
class ClaimController extends Controller
{
    /**
     * 预览服务领取入口的有限信息，不返回顾客隐私资料。
     *
     * @param  string  $token  不可猜测的服务领取凭证，仅用于校验且不得写入日志。
     * @param  RouteParametersRequest  $request  路径凭证校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{service_id: int, store_name: string, expires_at: string, available: bool}}
     */
    #[Get('claim-links/{token}', name: 'customer.claim.preview')]
    #[Middleware(['auth:sanctum', 'customer'])]
    public function preview(string $token, RouteParametersRequest $request, ServiceClaimService $claims): array
    {
        return $claims->preview($token);
    }

    /**
     * 消费者登录后主动确认领取服务方案。
     *
     * @param  string  $token  已验证的服务领取凭证。
     * @param  ClaimRequest  $request  消费者确认领取的请求内容。
     * @return array{0: int, 1: string}|array{0: int, 1: array{claim_id: int, service_id: int, outfit_id: int, claimed_at: string}}
     */
    #[Post('claim-links/{token}/claim', name: 'customer.claim.claim')]
    #[Middleware(['auth:sanctum', 'customer'])]
    public function claim(string $token, ClaimRequest $request, ServiceClaimService $claims): array
    {
        return $claims->claim($token, $request->user());
    }
}
