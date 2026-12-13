<?php

namespace Database\Factories;

use App\Models\PaymentAttempt;
use App\Models\PaymentOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentAttempt>
 */
class PaymentAttemptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_order_id' => PaymentOrder::factory(),
            'attempt_number' => 1,
            'provider' => 'mock',
            'status' => 'succeeded',
            'provider_reference' => 'mock-'.fake()->uuid(),
        ];
    }
}
