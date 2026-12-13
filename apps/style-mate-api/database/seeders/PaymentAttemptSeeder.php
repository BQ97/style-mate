<?php

namespace Database\Seeders;

use App\Models\PaymentOrder;
use Illuminate\Database\Seeder;

class PaymentAttemptSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        PaymentOrder::query()->where('status', 'paid')->each(function (PaymentOrder $order): void {
            $order->attempts()->firstOrCreate(
                ['attempt_number' => 1],
                ['provider' => 'mock', 'status' => 'succeeded', 'provider_reference' => 'seeded-'.$order->id],
            );
        });
    }
}
