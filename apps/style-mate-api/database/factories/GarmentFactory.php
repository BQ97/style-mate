<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Garment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Garment>
 */
class GarmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => null,
            'customer_id' => Customer::factory(),
            'created_by_employee_id' => null,
            'image_ref' => null,
            'category' => 'tops',
            'subcategory' => fn (array $attributes): ?string => ($attributes['category'] ?? null) === 'bottoms'
                ? 'pants'
                : null,
            'color' => fake()->safeColorName(),
            'secondary_color' => null,
            'pattern' => null,
            'gender' => 'unisex',
            'top_role' => fn (array $attributes): ?string => match ($attributes['category'] ?? null) {
                'tops' => 'base',
                'outerwear' => 'outer',
                default => null,
            },
            'seasons' => [],
            'occasions' => [],
            'source' => 'manual',
            'size' => null,
            'brand' => null,
            'price' => null,
            'sale_status' => null,
            'notes' => null,
        ];
    }
}
