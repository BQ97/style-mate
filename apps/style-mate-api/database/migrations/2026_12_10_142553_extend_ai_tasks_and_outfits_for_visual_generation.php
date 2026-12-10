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
        Schema::table('garments', function (Blueprint $table) {
            $table->foreignId('recognition_task_id')->nullable()->constrained('ai_tasks')->restrictOnDelete();
        });

        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->foreignId('outfit_id')->nullable()->constrained('outfits')->restrictOnDelete();
            $table->string('error_code', 100)->nullable();
            $table->boolean('is_simulated')->default(false)->comment('是否为模拟任务结果')->change();
            $table->index(['outfit_id', 'created_at'], 'ai_tasks_outfit_history_idx');
        });

        Schema::table('outfits', function (Blueprint $table) {
            $table->text('mannequin_image_ref')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('garments', function (Blueprint $table) {
            $table->dropForeign(['recognition_task_id']);
            $table->dropColumn('recognition_task_id');
        });

        Schema::table('outfits', function (Blueprint $table) {
            $table->dropColumn('mannequin_image_ref');
        });

        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->dropIndex('ai_tasks_outfit_history_idx');
            $table->dropForeign(['outfit_id']);
            $table->dropColumn('outfit_id');
            $table->dropColumn('error_code');
            $table->boolean('is_simulated')->default(true)->change();
        });
    }
};
