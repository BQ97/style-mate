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
        Schema::create('privacy_retention_policies', function (Blueprint $table) {
            $table->id()->comment('图片用途保留策略唯一标识');
            $table->string('purpose', 50)->unique()->comment('适用的图片用途');
            $table->unsignedInteger('retention_days')->comment('保留天数，0 表示任务完成后即可清理');
            $table->boolean('enabled')->default(true)->comment('是否执行该保留策略');
            $table->timestamp('last_cleanup_at')->nullable()->comment('最近一次清理完成时间');
            $table->string('last_cleanup_status', 20)->nullable()->comment('最近一次清理状态');
            $table->string('last_cleanup_error_code', 100)->nullable()->comment('最近一次清理失败码');
            $table->foreignId('updated_by_manager_id')->nullable()->constrained('managers')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('privacy_retention_policies');
    }
};
