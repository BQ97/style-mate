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
        foreach (['garments', 'ai_tasks', 'outfits'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('taxonomy_version_id')->nullable()
                    ->constrained('garment_taxonomy_versions')->restrictOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['garments', 'ai_tasks', 'outfits'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('taxonomy_version_id');
            });
        }
    }
};
