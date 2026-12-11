<?php

use App\Http\Middleware\ApiResponseMiddleware;
use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\EnsureEmployee;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            require base_path('routes/api.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->appendToGroup('api', ApiResponseMiddleware::class);
        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'admin' => EnsureAdministrator::class,
            'customer' => EnsureCustomer::class,
            'employee' => EnsureEmployee::class,
        ]);
        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') ? null : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Exception $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($exception instanceof ValidationException) {
                return response()->json([
                    'ret' => $exception->status,
                    'data' => null,
                    'msg' => $exception->validator->errors()->first(),
                ]);
            }

            if ($exception instanceof AuthenticationException) {
                return response()->json([
                    'ret' => 401,
                    'data' => null,
                    'msg' => $exception->getMessage(),
                ]);
            }

            if ($exception instanceof AccessDeniedHttpException) {
                return response()->json([
                    'ret' => 403,
                    'data' => null,
                    'msg' => 'Access Denied',
                ]);
            }

            if ($exception instanceof AuthorizationException) {
                return response()->json([
                    'ret' => 403,
                    'data' => null,
                    'msg' => '权限不足',
                ]);
            }

            if ($exception instanceof HttpException) {
                $payload = [
                    'ret' => $exception->getStatusCode(),
                    'data' => null,
                    'msg' => $exception instanceof NotFoundHttpException
                        ? 'Not Found'
                        : ($exception->getStatusCode() >= 500 && ! config('app.debug') ? 'Server Error' : $exception->getMessage()),
                ];

                if (config('app.debug')) {
                    $payload['ext'] = [
                        'message' => $exception->getMessage(),
                        'type' => get_class($exception),
                        'file' => $exception->getFile(),
                        'line' => $exception->getLine(),
                        'trace' => $exception->getTrace(),
                    ];
                }

                return response()->json($payload);
            }

            $payload = [
                'ret' => 500,
                'data' => null,
                'msg' => config('app.debug') ? $exception->getMessage() : 'Server Error',
            ];

            if (config('app.debug')) {
                $payload['ext'] = [
                    'message' => $exception->getMessage(),
                    'type' => get_class($exception),
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                    'trace' => $exception->getTrace(),
                ];
            }

            return response()->json($payload);
        });
    })->create();
