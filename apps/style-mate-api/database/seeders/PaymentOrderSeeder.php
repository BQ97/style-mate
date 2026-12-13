<?php

namespace Database\Seeders;

use App\Models\PaymentOrder;
use Illuminate\Database\Seeder;

class PaymentOrderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        PaymentOrder::factory()->count(3)->create();
    }
}
