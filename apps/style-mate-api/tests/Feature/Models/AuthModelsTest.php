<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\ServiceClaimLink;
use App\Models\StoreInvitation;

test('account serialization omits private contact and WeChat identifiers', function (string $modelClass) {
    $account = $modelClass::factory()->make([
        'mobile' => '13800000000',
        'mini_appid' => 'mini-app-id',
        'mini_openid' => 'mini-open-id',
        'serv_appid' => 'service-app-id',
        'serv_openid' => 'service-open-id',
        'unionid' => 'union-id',
    ]);

    expect($account->toArray())
        ->not->toHaveKeys(['mobile', 'mini_appid', 'mini_openid', 'serv_appid', 'serv_openid', 'unionid']);
})->with([
    'employee' => Employee::class,
    'customer' => Customer::class,
]);

test('manager serialization omits credentials', function () {
    $manager = Manager::factory()->make();

    expect($manager->toArray())->not->toHaveKeys(['mobile', 'password', 'remember_token']);
});

test('invitation and claim-link serialization omits token hashes', function (string $modelClass) {
    $record = $modelClass::make(['token_hash' => str_repeat('a', 64)]);

    expect($record->toArray())->not->toHaveKey('token_hash');
})->with([
    'store invitation' => StoreInvitation::class,
    'service claim link' => ServiceClaimLink::class,
]);
