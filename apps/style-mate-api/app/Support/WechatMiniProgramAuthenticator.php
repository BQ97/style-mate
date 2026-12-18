<?php

namespace App\Support;

use EasyWeChat\Kernel\Exceptions\HttpException;
use Illuminate\Support\Facades\Log;
use Overtrue\LaravelWeChat\EasyWeChat;

class WechatMiniProgramAuthenticator
{
    /**
     * Resolve a phone number from a WeChat phone authorization code.
     */
    public function authorizedMobile(string $miniApp, string $phoneCode): string
    {
        $miniAppConfig = config("easywechat.mini_app.{$miniApp}");
        $appId = $miniAppConfig['app_id'] ?? null;
        $secret = $miniAppConfig['secret'] ?? null;

        if (! is_string($appId) || $appId === '' || ! is_string($secret) || $secret === '') {
            Log::error('WeChat mini-program credentials are not configured.', [
                'mini_app' => $miniApp,
            ]);

            abort(503, '微信手机号服务暂不可用。');
        }

        try {
            $phone = EasyWeChat::miniApp($miniApp)->getUtils()->getPhoneNumber($phoneCode);
        } catch (HttpException) {
            Log::warning('WeChat phone authorization failed.', [
                'mini_app' => $miniApp,
            ]);

            abort(401, '微信手机号授权无效或已过期。');
        }

        $mobile = $phone['phone_info']['phoneNumber'] ?? null;

        if (! is_string($mobile) || preg_match('/^\+?[0-9]{7,20}$/', $mobile) !== 1) {
            abort(401, '微信手机号授权无效或已过期。');
        }

        return $mobile;
    }

    /**
     * Exchange WeChat authorization codes for an application identity and phone number.
     *
     * @return array{app_id: string, openid: string, unionid: string|null, mobile: string}
     */
    public function authenticate(string $miniApp, string $loginCode, string $phoneCode): array
    {
        $miniAppConfig = config("easywechat.mini_app.{$miniApp}");
        $appId = $miniAppConfig['app_id'] ?? null;
        $secret = $miniAppConfig['secret'] ?? null;

        if (! is_string($appId) || $appId === '' || ! is_string($secret) || $secret === '') {
            Log::error('WeChat mini-program credentials are not configured.', [
                'mini_app' => $miniApp,
            ]);

            abort(503, '微信登录服务暂不可用。');
        }

        try {
            $miniProgram = EasyWeChat::miniApp($miniApp);
            $session = $miniProgram->getUtils()->codeToSession($loginCode);
            $phone = $miniProgram->getUtils()->getPhoneNumber($phoneCode);
        } catch (HttpException $exception) {
            Log::warning('WeChat mini-program authorization failed.', [
                'mini_app' => $miniApp,
                'error' => $exception->getMessage(),
            ]);

            abort(401, '微信授权失败，请重新登录。');
        }

        $openid = $session['openid'] ?? null;
        $mobile = $phone['phone_info']['phoneNumber'] ?? null;

        if (! is_string($openid) || $openid === '' || ! is_string($mobile) || $mobile === '') {
            abort(401, '微信授权失败，请重新登录。');
        }

        $unionid = $session['unionid'] ?? null;

        return [
            'app_id' => $appId,
            'openid' => $openid,
            'unionid' => is_string($unionid) && $unionid !== '' ? $unionid : null,
            'mobile' => $mobile,
        ];
    }
}
