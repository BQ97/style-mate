<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\ServiceClaim;
use App\Models\ServiceClaimLink;
use App\Models\ServiceRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceClaim>
 */
class ServiceClaimFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_id' => ServiceRecord::factory(),
            'claim_link_id' => fn (array $attributes) => ServiceClaimLink::factory()
                ->state(['service_id' => $attributes['service_id']]),
            'customer_id' => Customer::factory(),
        ];
    }
}
