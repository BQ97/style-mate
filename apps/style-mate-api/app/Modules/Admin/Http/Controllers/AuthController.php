<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Http\Requests\BasicRequest;
use App\Models\Manager;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Support\Facades\Hash;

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
        $field = isset($param['email']) ? 'email' : 'mobile';
        $manager = Manager::query()->where($field, $param[$field])->first();

        if (! $manager || ! Hash::check($param['password'], $manager->password)) {
            return [401, '账号或密码错误。'];
        }

        $manager->forceFill(['last_login_at' => now()])->save();
        $accessToken = $manager->createToken('admin')->plainTextToken;

        return [200, [
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'manager' => $manager->only(['id', 'name', 'email', 'role']),
        ]];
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
        $manager = $request->user();

        if (! $manager instanceof Manager) {
            return [403, '管理员权限不足。'];
        }

        $manager->currentAccessToken()?->delete();

        return [200, ['revoked' => true]];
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
        $manager = $request->user();

        if (! $manager instanceof Manager) {
            return [403, '管理员权限不足。'];
        }

        return [200, ['manager' => $manager->only(['id', 'name', 'email', 'role'])]];
    }
}
