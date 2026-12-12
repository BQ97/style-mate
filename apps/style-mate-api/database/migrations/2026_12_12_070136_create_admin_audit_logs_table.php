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
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id()->comment('管理操作审计记录唯一标识');
            $table->foreignId('manager_id')->constrained('managers')->restrictOnDelete();
            $table->string('action', 100)->comment('执行的管理操作');
            $table->string('subject_type', 100)->comment('被操作资源类型');
            $table->string('subject_id', 64)->nullable()->comment('被操作资源标识');
            $table->json('old_values')->nullable()->comment('脱敏后的变更前字段');
            $table->json('new_values')->nullable()->comment('脱敏后的变更后字段');
            $table->string('request_id', 100)->nullable()->comment('关联请求标识');
            $table->string('ip_address', 45)->nullable()->comment('管理操作来源地址');
            $table->timestamp('created_at')->useCurrent()->comment('操作时间');

            $table->index(['manager_id', 'created_at'], 'admin_audit_manager_created_idx');
            $table->index(['subject_type', 'subject_id', 'created_at'], 'admin_audit_subject_created_idx');
            $table->index(['action', 'created_at'], 'admin_audit_action_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
    }
};
