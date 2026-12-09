<?php

use App\Modules\Admin\Http\Controllers\HealthController;
use App\Routing\AttributeRouteRegistrar;
use App\Routing\AttributeRouteScanner;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

test('each module health route is discovered and uses the API response contract', function (string $module) {
    $this->getJson("/api/{$module}/health")
        ->assertOk()
        ->assertExactJson(['ret' => 200, 'data' => ['module' => $module], 'msg' => 'ok']);

    $route = Route::getRoutes()->getByName("{$module}.health");

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('api');
})->with(['admin', 'employee', 'customer']);

test('the existing user route remains registered at its original path', function () {
    $route = Route::getRoutes()->match(Request::create('/user', 'GET'));

    expect($route->uri())->toBe('user')
        ->and($route->gatherMiddleware())->toContain('auth:sanctum');
});

test('controller attributes register methods, prefixes, middleware and constraints', function () {
    $appPath = app_path();
    $fixturePath = base_path('tests/Fixtures');
    require_once $fixturePath.'/Routing/FixtureController.php';
    app()->useAppPath($fixturePath);
    config()->set('attribute-route.paths', [$fixturePath.'/Routing']);
    config()->set('attribute-route.groups.fixture', ['prefix' => 'api/fixture', 'middleware' => ['api']]);

    try {
        (new AttributeRouteRegistrar(new AttributeRouteScanner))->registerRoutes('fixture');
    } finally {
        app()->useAppPath($appPath);
    }

    Route::getRoutes()->refreshNameLookups();

    $this->getJson('/api/fixture/items/12')->assertOk()->assertExactJson(['id' => '12']);
    $this->postJson('/api/fixture/items')->assertOk()->assertExactJson(['created' => true]);
    $this->getJson('/api/fixture/items/invalid')->assertJsonPath('ret', 404);

    expect(Route::getRoutes()->getByName('fixture.show')->gatherMiddleware())
        ->toBe(['api', 'throttle:60,1', SubstituteBindings::class]);
});

test('attribute registration rejects collisions with existing routes', function (string $method, string $uri, ?string $name, string $message) {
    Route::match([$method], 'api/admin/existing', [HealthController::class, 'show'])->name('existing.route');

    $scanner = Mockery::mock(AttributeRouteScanner::class);
    $scanner->shouldReceive('scan')->once()->andReturn([[
        'controller' => HealthController::class,
        'method' => 'show',
        'uri' => $uri,
        'http_method' => 'GET',
        'name' => $name,
        'middleware' => [],
        'where' => [],
    ]]);

    expect(fn () => (new AttributeRouteRegistrar($scanner))->registerRoutes())
        ->toThrow(RuntimeException::class, $message);
})->with([
    ['GET', 'existing', null, 'Duplicate route detected'],
    ['HEAD', 'existing', null, 'Duplicate route detected'],
    ['GET', 'other', 'existing.route', 'Duplicate route name detected'],
]);

test('attribute registration rejects an unconfigured group', function () {
    config()->set('attribute-route.groups.admin', null);

    $scanner = Mockery::mock(AttributeRouteScanner::class);
    $scanner->shouldReceive('scan')->once()->andReturn([[
        'controller' => HealthController::class,
        'method' => 'show',
        'uri' => 'health',
        'http_method' => 'GET',
        'name' => null,
        'middleware' => [],
        'where' => [],
    ]]);

    expect(fn () => (new AttributeRouteRegistrar($scanner))->registerRoutes())
        ->toThrow(RuntimeException::class, 'Route group is not configured');
});
