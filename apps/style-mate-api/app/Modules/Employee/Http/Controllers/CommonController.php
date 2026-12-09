<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Shared\WechatPhoneLoginRequest;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('employee')]
class CommonController extends Controller
{
    /**
     * 登录，使用微信手机号一键登录并签发 Sanctum Token。
     *
     * @param  WechatPhoneLoginRequest  $request  微信登录凭证和手机号授权凭证。
     * @return array{0: int, 1: string}|array{0: int, 1: array{access_token: string, token_type: 'Bearer', employee: array{id: int, name: string|null, role: string}}}
     */
    #[Post('auth/wechat/phone-login', name: 'employee.common.login')]
    public function login(WechatPhoneLoginRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验微信登录码和手机号授权码，验证员工身份并签发 Sanctum Token。
        return $this->notImplemented();
    }

    /**
     * 退出登录，撤销当前 Sanctum Token。
     *
     * @param  BasicRequest  $request  当前已认证请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{revoked: bool}}
     */
    #[Post('auth/logout', name: 'employee.common.logout')]
    #[Middleware('auth:sanctum')]
    public function logout(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 撤销当前请求对应的 Sanctum Token。
        return $this->notImplemented();
    }
}
