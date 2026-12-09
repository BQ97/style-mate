<?php

use Illuminate\Support\Facades\Route;

test('the API middleware wraps non-success tuples and leaves other responses unchanged', function () {
    Route::middleware('api')->prefix('api/test')->group(function () {
        Route::get('error', fn () => [422, 'Invalid']);
        Route::get('object', fn () => response()->json(['value' => 1], 201));
        Route::get('text', fn () => response('plain', 202));
    });

    $this->getJson('/api/test/error')->assertOk()
        ->assertExactJson(['ret' => 422, 'data' => null, 'msg' => 'Invalid']);
    $this->getJson('/api/test/object')->assertCreated()->assertExactJson(['value' => 1]);
    $this->get('/api/test/text')->assertAccepted()->assertSeeText('plain');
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
