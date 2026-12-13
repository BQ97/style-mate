<?php

namespace App\Providers;

use App\Support\MockPaymentGateway;
use App\Support\Paginator;
use App\Support\PaymentGateway;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public array $bindings = [
        LengthAwarePaginator::class => Paginator::class,
        PaymentGateway::class => MockPaymentGateway::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('database.default') === 'pgsql') {
            putenv('PGGSSENCMODE=disable');
        }

        Validator::extend('mobile', function (string $_attribute, mixed $value): bool {
            return is_string($value) && preg_match('/^1[3-9]\d{9}$/', $value) === 1;
        }, '手机号格式错误');
    }
}
