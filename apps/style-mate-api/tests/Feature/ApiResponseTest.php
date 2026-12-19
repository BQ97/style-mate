<?php

use App\Models\Customer;
use EasyWeChat\Kernel\Exceptions\HttpException;
use EasyWeChat\MiniApp\Application as MiniAppApplication;
use EasyWeChat\MiniApp\Utils;
use Illuminate\Support\Facades\Route;

test('the API middleware wraps non-success tuples and leaves other responses unchanged', function () {
    Route::middleware('api')->prefix('api/test')->group(function () {
        Route::get('error', fn () => [422, 'Invalid']);
        Route::get('error-data', fn () => [409, ['message' => 'Conflict', 'task_id' => 7]]);
        Route::get('object', fn () => response()->json(['value' => 1], 201));
        Route::get('text', fn () => response('plain', 202));
    });

    $this->getJson('/api/test/error')->assertOk()
        ->assertExactJson(['ret' => 422, 'data' => null, 'msg' => 'Invalid']);
    $this->getJson('/api/test/error-data')->assertOk()
        ->assertJsonPath('ret', 409)
        ->assertJsonPath('data.task_id', 7)
        ->assertJsonPath('msg', json_encode(['message' => 'Conflict', 'task_id' => 7], JSON_UNESCAPED_UNICODE));
    $this->getJson('/api/test/object')->assertCreated()->assertExactJson(['value' => 1]);
    $this->get('/api/test/text')->assertAccepted()->assertSeeText('plain');
});

test('employee login returns validation code 422 with a Chinese message when credentials are missing', function () {
    $this->postJson('/api/employee/auth/wechat/phone-login', [
        'login_code' => '',
        'phone_code' => '',
    ])->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('data', null)
        ->assertJsonPath('msg', '微信登录凭证不能为空。');
});

test('employee login returns an authentication error when WeChat rejects the login code', function () {
    config()->set('app.debug', false);
    config()->set('easywechat.mini_app.employee.app_id', 'wx-test');
    config()->set('easywechat.mini_app.employee.secret', 'test-secret');

    $utils = Mockery::mock(Utils::class);
    $utils->shouldReceive('codeToSession')
        ->once()
        ->with('login-code')
        ->andThrow(new HttpException('invalid code'));

    $miniProgram = Mockery::mock(MiniAppApplication::class);
    $miniProgram->shouldReceive('getUtils')->once()->andReturn($utils);
    app()->instance('easywechat.mini_app.employee', $miniProgram);

    $this->postJson('/api/employee/auth/wechat/phone-login', [
        'login_code' => 'login-code',
        'phone_code' => 'phone-code',
    ])->assertOk()
        ->assertExactJson([
            'ret' => 401,
            'data' => null,
            'msg' => '微信授权失败，请重新登录。',
        ]);
});

test('customer claim preview returns validation code 422 when the route token is too short', function () {
    $this->actingAs(Customer::factory()->make(['status' => 'active']), 'sanctum')
        ->getJson('/api/customer/claim-links/short')
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '领取凭证长度不能少于32个字符。');
});

test('API exceptions hide details when debug is disabled', function (string $path, int $code, string $message) {
    config()->set('app.debug', false);
    Route::get('/api/test/exception', fn () => throw new RuntimeException('private exception detail'));
    Route::get('/api/test/server-error', fn () => abort(503, 'private server detail'));

    $this->getJson($path)->assertOk()
        ->assertExactJson(['ret' => $code, 'data' => null, 'msg' => $message]);
})->with([
    ['/api/test/exception', 500, 'Server Error'],
    ['/api/test/server-error', 503, 'Server Error'],
    ['/api/test/missing', 404, 'Not Found'],
]);

test('API exceptions include details only when debug is enabled', function () {
    config()->set('app.debug', true);
    Route::get('/api/test/exception', fn () => throw new RuntimeException('debug detail'));

    $this->getJson('/api/test/exception')->assertOk()
        ->assertJsonPath('ret', 500)
        ->assertJsonPath('msg', 'debug detail')
        ->assertJsonPath('ext.message', 'debug detail');
});
