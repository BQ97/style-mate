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
        Schema::create('ai_tasks', function (Blueprint $table) {
            $table->id()->comment('AI 任务唯一标识');
            $table->foreignId('created_by_employee_id')->nullable()->comment('发起任务的员工账号 ID')->constrained('employees')->restrictOnDelete();
            $table->foreignId('created_by_customer_id')->nullable()->comment('发起任务的消费者账号 ID')->constrained('customers')->restrictOnDelete();
            $table->foreignId('store_id')->nullable()->comment('任务所属门店 ID；消费者任务为空')->constrained()->restrictOnDelete();
            $table->enum('task_type', ['recognition', 'try_on', 'outfit'])->comment('任务类型');
            $table->enum('status', ['pending', 'processing', 'succeeded', 'failed'])->comment('任务处理状态');
            $table->boolean('is_simulated')->default(true)->comment('是否为模拟任务结果');
            $table->json('input')->default('{}')->comment('任务输入参数');
            $table->json('result')->nullable()->comment('任务结果数据');
            $table->text('error_message')->nullable()->comment('任务失败原因');
            $table->timestamp('deleted_at')->nullable()->comment('软删除时间');
            $table->timestamp('created_at')->nullable()->comment('任务创建时间');
            $table->timestamp('updated_at')->nullable()->comment('任务最后更新时间');

            $table->index(
                ['created_by_employee_id', 'task_type', 'created_at'],
                'ai_tasks_employee_history_idx'
            );
            $table->index(
                ['created_by_customer_id', 'task_type', 'created_at'],
                'ai_tasks_customer_history_idx'
            );
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE ai_tasks
                ADD CONSTRAINT ai_tasks_creator_check
                CHECK ((created_by_employee_id IS NOT NULL) <> (created_by_customer_id IS NOT NULL))'
            );
            DB::statement(
                'ALTER TABLE ai_tasks
                ADD CONSTRAINT ai_tasks_customer_store_check
                CHECK (created_by_customer_id IS NULL OR store_id IS NULL)'
            );
            DB::statement(
                "ALTER TABLE ai_tasks
                ADD CONSTRAINT ai_tasks_input_object_check
                CHECK (json_typeof(input) = 'object')"
            );
            DB::statement(
                "ALTER TABLE ai_tasks
                ADD CONSTRAINT ai_tasks_result_object_check
                CHECK (result IS NULL OR json_typeof(result) = 'object')"
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_tasks');
    }
};
