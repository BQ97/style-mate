<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payment_orders', function (Blueprint $table) {
            $table->id();
            $table->string('business_type', 32);
            $table->string('business_key', 128);
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by_employee_id')->constrained('employees')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->string('status', 20)->default('pending');
            $table->string('idempotency_key', 128);
            $table->json('snapshot');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['business_type', 'store_id', 'business_key'], 'payment_orders_business_unique');
            $table->unique(['store_id', 'idempotency_key'], 'payment_orders_idempotency_unique');
            $table->index(['store_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_orders');
    }
};
