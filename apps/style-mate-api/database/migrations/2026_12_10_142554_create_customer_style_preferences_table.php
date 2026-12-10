<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('customer_style_preferences', function (Blueprint $table) {
            $table->foreignId('customer_id')->primary()->constrained('customers')->cascadeOnDelete();
            $table->json('occasions')->default('[]');
            $table->json('styles')->default('[]');
            $table->json('preferred_colors')->default('[]');
            $table->json('avoided_colors')->default('[]');
            $table->json('seasons')->default('[]');
            $table->decimal('budget_max', 12, 2)->nullable();
            $table->json('size_preferences')->default('[]');
            $table->timestamps();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE customer_style_preferences ADD CONSTRAINT customer_style_preferences_arrays_check CHECK (json_typeof(occasions) = 'array' AND json_typeof(styles) = 'array' AND json_typeof(preferred_colors) = 'array' AND json_typeof(avoided_colors) = 'array' AND json_typeof(seasons) = 'array' AND json_typeof(size_preferences) = 'array')");
            DB::statement('ALTER TABLE customer_style_preferences ADD CONSTRAINT customer_style_preferences_budget_check CHECK (budget_max IS NULL OR budget_max >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_style_preferences');
    }
};
