<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Store;
use App\Models\StoreInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StoreInvitation>
 */
class StoreInvitationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'created_by_employee_id' => Employee::factory(),
            'token_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addDays(7),
            'revoked_at' => null,
            'used_by_employee_id' => null,
            'used_at' => null,
        ];
    }
}
