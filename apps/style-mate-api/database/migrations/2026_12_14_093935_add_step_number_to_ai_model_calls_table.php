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
            $table->unsignedSmallInteger('step_number')->default(0)->after('ai_task_attempt_id')
                ->comment('文本多步调用中的供应商请求序号，图片调用为 0');
            $table->index(['ai_task_attempt_id', 'step_number'], 'ai_model_call_attempt_step_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ai_model_calls', function (Blueprint $table) {
            $table->dropIndex('ai_model_call_attempt_step_idx');
            $table->dropColumn('step_number');
        });
    }
};
