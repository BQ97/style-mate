<?php

namespace Database\Factories;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'nickname' => fake()->firstName(),
            'mobile' => fake()->unique()->numerify('1##########'),
            'last_login_at' => null,
            'mini_appid' => null,
            'mini_openid' => null,
            'serv_appid' => null,
            'serv_openid' => null,
            'unionid' => null,
            'role' => 'employee',
            'status' => 'active',
        ];
    }
}
