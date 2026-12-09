<?php

namespace Database\Factories;

use App\Models\Outfit;
use App\Models\OutfitItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutfitItem>
 */
class OutfitItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outfit_id' => Outfit::factory(),
            'garment_id' => null,
            'item_snapshot' => [
                'category' => 'tops',
                'name' => fake()->word(),
            ],
            'position' => 0,
        ];
    }
}
