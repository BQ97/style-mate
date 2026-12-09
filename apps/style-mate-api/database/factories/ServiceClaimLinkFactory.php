<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\ServiceClaimLink;
use App\Models\ServiceRecord;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ServiceClaimLink>
 */
class ServiceClaimLinkFactory extends Factory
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
            'created_by_employee_id' => Employee::factory(),
            'token_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addDays(7),
            'revoked_at' => null,
        ];
    }
}
