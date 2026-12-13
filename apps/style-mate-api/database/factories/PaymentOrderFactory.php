<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\PaymentOrder;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentOrder>
 */
class PaymentOrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_type' => 'subscription',
            'business_key' => fake()->uuid(),
            'store_id' => Store::factory(),
            'created_by_employee_id' => Employee::factory(),
            'amount' => '99.00',
            'currency' => 'CNY',
            'status' => 'pending',
            'idempotency_key' => fake()->uuid(),
            'snapshot' => ['plan_code' => 'basic'],
        ];
    }
}
