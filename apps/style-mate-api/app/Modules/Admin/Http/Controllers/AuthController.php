<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Http\Requests\BasicRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('admin')]
class AuthController extends Controller
{
    /**
     * 管理员登录并签发 Sanctum 访问令牌。
     *
     * @param  AdminLoginRequest  $request  管理员邮箱或手机号及密码。
     * @return array{0: int, 1: string}|array{0: int, 1: array{access_token: string, token_type: 'Bearer', manager: array<string, mixed>}}
     */
    #[Post('auth/login', name: 'admin.auth.login')]
    public function login(AdminLoginRequest $request): array
    {
        $param = $request->validated();

        // TODO: 验证管理员账号并签发 Sanctum 令牌。
        return $this->notImplemented();
    }

    /**
     * 撤销当前管理员的访问令牌。
     *
     * @param  BasicRequest  $request  当前已认证管理员的请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{revoked: bool}}
     */
    #[Post('auth/logout', name: 'admin.auth.logout')]
    #[Middleware(['auth:sanctum', 'admin'])]
    public function logout(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 撤销当前管理员的 Sanctum 令牌。
        return $this->notImplemented();
    }

    /**
     * 返回当前已认证的管理员资料。
     *
     * @param  BasicRequest  $request  当前已认证管理员的请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{manager: array<string, mixed>}}
     */
    #[Get('auth/profile', name: 'admin.auth.profile')]
    #[Middleware(['auth:sanctum', 'admin'])]
    public function profile(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 返回当前管理员资料，不包含密码或令牌信息。
        return $this->notImplemented();
    }
}
