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
        Schema::create('ai_operation_configs', function (Blueprint $table) {
            $table->id()->comment('AI 功能运行配置唯一标识');
            $table->string('operation', 50)->unique()->comment('识别、方案、假人图或试穿操作');
            $table->string('provider', 100)->nullable()->comment('供应商标识，不含密钥');
            $table->string('model', 150)->nullable()->comment('模型标识');
            $table->boolean('enabled')->default(false)->comment('是否允许该操作执行');
            $table->unsignedInteger('timeout_seconds')->default(120)->comment('单次调用超时秒数');
            $table->unsignedSmallInteger('max_attempts')->default(1)->comment('最大执行尝试数');
            $table->json('options')->default('{}')->comment('经白名单校验的非密钥模型选项');
            $table->foreignId('updated_by_manager_id')->nullable()->constrained('managers')->restrictOnDelete();
            $table->timestamps();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE ai_operation_configs
                ADD CONSTRAINT ai_operation_configs_positive_limits_check
                CHECK (timeout_seconds > 0 AND max_attempts > 0)'
            );
            DB::statement(
                "ALTER TABLE ai_operation_configs
                ADD CONSTRAINT ai_operation_configs_options_object_check
                CHECK (json_typeof(options) = 'object')"
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_operation_configs');
    }
};
