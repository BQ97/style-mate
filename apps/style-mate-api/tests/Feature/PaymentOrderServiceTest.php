<?php

use App\Models\Employee;
use App\Models\PaymentOrder;
use App\Models\Store;
use App\Support\PaymentOrderService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function paymentAttributes(Store $store, Employee $employee): array
{
    return [
        'business_type' => 'subscription',
        'business_key' => 'purchase-1',
        'store_id' => $store->id,
        'created_by_employee_id' => $employee->id,
        'amount' => '99.00',
        'currency' => 'CNY',
        'snapshot' => ['plan_id' => 1, 'duration_days' => 30],
        'idempotency_key' => 'request-1',
    ];
}

test('creates one payment order for the same purchase intent', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $employee->id, 'manager_employee_id' => $employee->id]);
    $service = app(PaymentOrderService::class);

    $first = $service->create([...paymentAttributes($store, $employee), 'status' => 'paid', 'paid_at' => now()]);
    $second = $service->create(paymentAttributes($store, $employee));

    expect($second->id)->toBe($first->id)
        ->and($first->status)->toBe('pending')
        ->and($first->amount)->toBe('99.00')
        ->and($first->paid_at)->toBeNull();
    $this->assertModelExists($first);
    $this->assertDatabaseCount('payment_orders', 1);
});

test('rejects a changed amount for an existing purchase intent', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $employee->id, 'manager_employee_id' => $employee->id]);
    $service = app(PaymentOrderService::class);
    $service->create(paymentAttributes($store, $employee));

    expect(fn () => $service->create([...paymentAttributes($store, $employee), 'amount' => '100.00']))
        ->toThrow(DomainException::class);
    $this->assertDatabaseCount('payment_orders', 1);
});

test('keeps payment idempotency keys isolated by store', function () {
    $firstEmployee = Employee::factory()->create();
    $firstStore = Store::factory()->create(['created_by_employee_id' => $firstEmployee->id, 'manager_employee_id' => $firstEmployee->id]);
    $secondEmployee = Employee::factory()->create();
    $secondStore = Store::factory()->create(['created_by_employee_id' => $secondEmployee->id, 'manager_employee_id' => $secondEmployee->id]);
    $service = app(PaymentOrderService::class);

    $first = $service->create(paymentAttributes($firstStore, $firstEmployee));
    $second = $service->create(paymentAttributes($secondStore, $secondEmployee));

    expect($second->id)->not->toBe($first->id);
    $this->assertDatabaseCount('payment_orders', 2);
});

test('rejects one store reusing a payment key for another purchase', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $employee->id, 'manager_employee_id' => $employee->id]);
    $service = app(PaymentOrderService::class);
    $service->create(paymentAttributes($store, $employee));

    expect(fn () => $service->create([...paymentAttributes($store, $employee), 'business_key' => 'purchase-2']))
        ->toThrow(DomainException::class);
    $this->assertDatabaseCount('payment_orders', 1);
});

test('rejects payment orders outside store subscriptions', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $employee->id, 'manager_employee_id' => $employee->id]);
    $service = app(PaymentOrderService::class);

    expect(fn () => $service->create([...paymentAttributes($store, $employee), 'business_type' => 'service']))
        ->toThrow(InvalidArgumentException::class);
    $this->assertDatabaseCount('payment_orders', 0);
});

test('records failed payment and activates once after a successful retry', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $employee->id, 'manager_employee_id' => $employee->id]);
    $service = app(PaymentOrderService::class);
    $order = $service->create(paymentAttributes($store, $employee));
    $activations = 0;
    $activate = function (PaymentOrder $paidOrder) use (&$activations): void {
        $activations++;
        expect($paidOrder->status)->toBe('paid');
    };

    $failed = $service->simulate($order->id, false, $activate);
    $paid = $service->simulate($order->id, true, $activate);
    $service->simulate($order->id, true, $activate);

    expect($failed->status)->toBe('failed')
        ->and($paid->status)->toBe('paid')
        ->and($paid->paid_at)->not->toBeNull()
        ->and($activations)->toBe(1);
    $this->assertDatabaseHas('payment_attempts', [
        'payment_order_id' => $order->id,
        'attempt_number' => 1,
        'provider' => 'mock',
        'status' => 'failed',
        'error_code' => 'mock_payment_failed',
    ]);
    $this->assertDatabaseHas('payment_attempts', [
        'payment_order_id' => $order->id,
        'attempt_number' => 2,
        'provider' => 'mock',
        'status' => 'succeeded',
    ]);
    $this->assertDatabaseCount('payment_attempts', 2);
});

test('rolls back payment if subscription activation fails', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $employee->id, 'manager_employee_id' => $employee->id]);
    $service = app(PaymentOrderService::class);
    $order = $service->create(paymentAttributes($store, $employee));

    expect(fn () => $service->simulate($order->id, true, fn (): never => throw new RuntimeException('activation failed')))
        ->toThrow(RuntimeException::class);

    expect($order->fresh()->status)->toBe('pending');
    $this->assertDatabaseCount('payment_attempts', 0);
});
