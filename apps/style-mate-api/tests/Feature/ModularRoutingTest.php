<?php

use App\Models\Employee;
use App\Models\Manager;
use App\Modules\Admin\Http\Controllers\HealthController;
use App\Routing\AttributeRouteRegistrar;
use App\Routing\AttributeRouteScanner;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

uses(LazilyRefreshDatabase::class);

test('each module health route is discovered and uses the API response contract', function (string $module) {
    $this->getJson("/api/{$module}/health")
        ->assertOk()
        ->assertExactJson(['ret' => 200, 'data' => ['module' => $module], 'msg' => 'ok']);

    $route = Route::getRoutes()->getByName("{$module}.health");

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('api');
})->with(['admin', 'employee', 'customer']);

test('admin endpoints use their approved paths and protect private routes', function () {
    $routes = [
        'admin.auth.login' => ['POST', 'api/admin/auth/login', false],
        'admin.auth.logout' => ['POST', 'api/admin/auth/logout', true],
        'admin.auth.profile' => ['GET', 'api/admin/auth/profile', true],
        'admin.dashboard.overview' => ['GET', 'api/admin/dashboard/overview', true],
        'admin.store.index' => ['GET', 'api/admin/stores', true],
        'admin.store.show' => ['GET', 'api/admin/stores/{storeId}', true],
        'admin.employee.index' => ['GET', 'api/admin/employees', true],
        'admin.employee.show' => ['GET', 'api/admin/employees/{employeeId}', true],
        'admin.employee.update-status' => ['PATCH', 'api/admin/employees/{employeeId}/status', true],
        'admin.customer.index' => ['GET', 'api/admin/customers', true],
        'admin.customer.show' => ['GET', 'api/admin/customers/{customerId}', true],
        'admin.customer.update-status' => ['PATCH', 'api/admin/customers/{customerId}/status', true],
        'admin.service-claim.index' => ['GET', 'api/admin/service-claims', true],
        'admin.service-claim.show' => ['GET', 'api/admin/service-claims/{claimId}', true],
        'admin.ai-task.index' => ['GET', 'api/admin/ai-tasks', true],
        'admin.ai-task.show' => ['GET', 'api/admin/ai-tasks/{taskId}', true],
    ];

    foreach ($routes as $name => [$method, $uri, $requiresAuthentication]) {
        $route = Route::getRoutes()->getByName($name);

        expect($route)->not->toBeNull()
            ->and($route->uri())->toBe($uri)
            ->and($route->methods())->toContain($method);

        if ($requiresAuthentication) {
            expect($route->gatherMiddleware())->toContain('auth:sanctum');
            expect($route->gatherMiddleware())->toContain('admin');
        } else {
            expect($route->gatherMiddleware())->not->toContain('auth:sanctum');
            expect($route->gatherMiddleware())->not->toContain('admin');
        }
    }
});

test('admin routes reject authenticated employee accounts', function () {
    config()->set('app.debug', false);

    $this->actingAs(new Employee, 'sanctum')
        ->getJson('/api/admin/dashboard/overview')
        ->assertOk()
        ->assertExactJson(['ret' => 403, 'data' => null, 'msg' => '管理员权限不足。']);
});

test('admin routes return an authentication error without a token', function () {
    $this->getJson('/api/admin/dashboard/overview')
        ->assertOk()
        ->assertExactJson(['ret' => 401, 'data' => null, 'msg' => 'Unauthenticated.']);
});

test('admin routes allow active manager accounts to reach the dashboard', function () {
    $this->actingAs(new Manager(['status' => 'active']), 'sanctum')
        ->getJson('/api/admin/dashboard/overview')
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.stores', 0);
});

test('admin login returns a validation response for a non-string username', function () {
    $this->postJson('/api/admin/auth/login', [
        'username' => ['invalid'],
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '用户名必须是字符串。');
});

test('admin login rejects an empty credential payload', function () {
    $this->postJson('/api/admin/auth/login', [])
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('data', null)
        ->assertJsonPath('msg', '用户名不能为空。');
});

test('admin login requires a password', function () {
    $this->postJson('/api/admin/auth/login', ['username' => 'admin@example.com'])
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '密码不能为空。');
});

test('admin login requires username even when the old email field is supplied', function () {
    $this->postJson('/api/admin/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '用户名不能为空。');
});

test('the employee profile route is registered with authentication and employee scope', function () {
    $route = Route::getRoutes()->match(Request::create('/api/employee/system/profile', 'GET'));

    expect($route->uri())->toBe('api/employee/system/profile')
        ->and($route->gatherMiddleware())->toContain('auth:sanctum', 'employee');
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
