<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Shared\WechatPhoneLoginRequest;
use App\Models\Employee;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\WechatMiniProgramAuthenticator;

#[RouteGroup('employee')]
class CommonController extends Controller
{
    /**
     * 登录，使用微信手机号一键登录并签发 Sanctum Token。
     *
     * @param  WechatPhoneLoginRequest  $request  微信登录凭证和手机号授权凭证。
     * @return array{0: int, 1: string}|array{0: int, 1: array{access_token: string, token_type: 'Bearer', mobile_update_required: bool, employee: array{id: int, name: string|null, role: string}}}
     */
    #[Post('auth/wechat/phone-login', name: 'employee.common.login')]
    public function login(WechatPhoneLoginRequest $request, WechatMiniProgramAuthenticator $authenticator): array
    {
        $param = $request->validated();
        $identity = $authenticator->authenticate('employee', $param['login_code'], $param['phone_code']);
        $employeeByOpenId = Employee::query()
            ->where('mini_appid', $identity['app_id'])
            ->where('mini_openid', $identity['openid'])
            ->first();
        $employeeByMobile = Employee::query()->where('mobile', $identity['mobile'])->first();

        if ($employeeByOpenId && $employeeByMobile && ! $employeeByOpenId->is($employeeByMobile)) {
            return [409, '当前微信账号与手机号绑定不一致。'];
        }

        $employee = $employeeByOpenId ?? $employeeByMobile ?? new Employee;

        if ($employee->exists && $employee->status !== 'active') {
            return [403, '员工账号已停用。'];
        }

        $mobileUpdateRequired = $employee->exists && $employeeByOpenId?->is($employee)
            && $employee->mobile !== null
            && $employee->mobile !== $identity['mobile'];

        $employee->last_login_at = now();

        if ($identity['unionid'] !== null && ($employee->mini_openid === null || $employeeByOpenId?->is($employee))) {
            $employee->unionid = $identity['unionid'];
        }

        if (! $employee->exists || $employee->mobile === null) {
            $employee->mobile = $identity['mobile'];
        }

        if (! $employee->exists || $employee->mini_openid === null) {
            $employee->mini_appid = $identity['app_id'];
            $employee->mini_openid = $identity['openid'];
        }

        $employee->role ??= 'employee';
        $employee->save();

        return [200, [
            'access_token' => $employee->createToken('employee')->plainTextToken,
            'token_type' => 'Bearer',
            'mobile_update_required' => (bool) $mobileUpdateRequired,
            'employee' => $employee->only(['id', 'name', 'role']),
        ]];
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
        $employee = $request->user();

        if (! $employee instanceof Employee) {
            return [403, '员工权限不足。'];
        }

        $employee->tokens()->delete();

        return [200, ['revoked' => true]];
    }
}
