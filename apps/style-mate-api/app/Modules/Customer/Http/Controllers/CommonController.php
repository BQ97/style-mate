<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Shared\WechatPhoneLoginRequest;
use App\Models\Customer;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\WechatMiniProgramAuthenticator;

#[RouteGroup('customer')]
class CommonController extends Controller
{
    /**
     * 登录，使用微信手机号一键登录并签发 Sanctum Token。
     *
     * @param  WechatPhoneLoginRequest  $request  微信登录凭证和手机号授权凭证。
     * @return array{0: int, 1: string}|array{0: int, 1: array{access_token: string, token_type: 'Bearer', mobile_update_required: bool, customer: array{id: int, name: string|null}}}
     */
    #[Post('auth/wechat/phone-login', name: 'customer.common.login')]
    public function login(WechatPhoneLoginRequest $request, WechatMiniProgramAuthenticator $authenticator): array
    {
        $param = $request->validated();
        $identity = $authenticator->authenticate('customer', $param['login_code'], $param['phone_code']);
        $customerByOpenId = Customer::query()
            ->where('mini_appid', $identity['app_id'])
            ->where('mini_openid', $identity['openid'])
            ->first();
        $customerByMobile = Customer::query()->where('mobile', $identity['mobile'])->first();

        if ($customerByOpenId && $customerByMobile && ! $customerByOpenId->is($customerByMobile)) {
            return [409, '当前微信账号与手机号绑定不一致。'];
        }

        $customer = $customerByOpenId ?? $customerByMobile ?? new Customer;

        if ($customer->exists && $customer->status !== 'active') {
            return [403, '顾客账号已停用。'];
        }

        $mobileUpdateRequired = $customer->exists && $customerByOpenId?->is($customer)
            && $customer->mobile !== null
            && $customer->mobile !== $identity['mobile'];

        $customer->last_login_at = now();

        if ($identity['unionid'] !== null && ($customer->mini_openid === null || $customerByOpenId?->is($customer))) {
            $customer->unionid = $identity['unionid'];
        }

        if (! $customer->exists || $customer->mobile === null) {
            $customer->mobile = $identity['mobile'];
        }

        if (! $customer->exists || $customer->mini_openid === null) {
            $customer->mini_appid = $identity['app_id'];
            $customer->mini_openid = $identity['openid'];
        }

        $customer->save();

        return [200, [
            'access_token' => $customer->createToken('customer')->plainTextToken,
            'token_type' => 'Bearer',
            'mobile_update_required' => (bool) $mobileUpdateRequired,
            'customer' => $customer->only(['id', 'name']),
        ]];
    }

    /**
     * 退出登录，撤销当前 Sanctum Token。
     *
     * @param  BasicRequest  $request  当前已认证请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{revoked: bool}}
     */
    #[Post('auth/logout', name: 'customer.common.logout')]
    #[Middleware('auth:sanctum')]
    public function logout(BasicRequest $request): array
    {
        $customer = $request->user();

        if (! $customer instanceof Customer) {
            return [403, '顾客权限不足。'];
        }

        $customer->tokens()->delete();

        return [200, ['revoked' => true]];
    }
}
