<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\UpdateCustomerPhoneRequest;
use App\Models\Customer;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\CustomerPhoneUpdater;
use App\Support\WechatMiniProgramAuthenticator;

#[RouteGroup('customer')]
#[Middleware(['auth:sanctum', 'customer'])]
class PhoneController extends Controller
{
    /**
     * Update the authenticated customer's phone using a WeChat authorization credential.
     *
     * @return array{0: int, 1: string|array{customer: array{id: int, mobile: string}, changes_remaining: int}}
     */
    #[Post('system/profile/phone', name: 'customer.phone.update')]
    public function update(
        UpdateCustomerPhoneRequest $request,
        WechatMiniProgramAuthenticator $authenticator,
        CustomerPhoneUpdater $updater,
    ): array {
        $customer = $request->user();

        if (! $customer instanceof Customer || $customer->status !== 'active') {
            return [403, '顾客权限不足。'];
        }

        $mobile = $authenticator->authorizedMobile('customer', $request->validated('phone_code'));

        return $updater->update($customer, $mobile);
    }
}
