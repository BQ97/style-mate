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
        Schema::table('ai_model_calls', function (Blueprint $table) {
            $table->json('processed_attachment_references')->nullable()->after('processed_dimensions');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ai_model_calls', function (Blueprint $table) {
            $table->dropColumn('processed_attachment_references');
        });
    }
};
