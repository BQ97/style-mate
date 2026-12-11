<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerStylePreference;
use Illuminate\Database\Seeder;

class CustomerStylePreferenceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Customer::factory()->count(3)->create()->each(function (Customer $customer): void {
            CustomerStylePreference::factory()->create(['customer_id' => $customer->id]);
        });
    }
}
