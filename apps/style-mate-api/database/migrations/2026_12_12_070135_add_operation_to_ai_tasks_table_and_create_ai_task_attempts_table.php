<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->string('operation', 50)->nullable()->comment('任务细分操作');
            $table->index(['operation', 'status', 'created_at'], 'ai_tasks_operation_status_created_idx');
        });

        DB::table('ai_tasks')->select(['id', 'input'])->whereNull('operation')->orderBy('id')
            ->chunkById(500, function (Collection $tasks): void {
                foreach ($tasks as $task) {
                    $input = is_array($task->input) ? $task->input : json_decode((string) $task->input, true);

                    if (! is_array($input) || ! is_string($input['operation'] ?? null) || $input['operation'] === '') {
                        continue;
                    }

                    DB::table('ai_tasks')->where('id', $task->id)->update(['operation' => $input['operation']]);
                }
            });

        Schema::create('ai_task_attempts', function (Blueprint $table) {
            $table->id()->comment('AI 任务执行尝试唯一标识');
            $table->foreignId('ai_task_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('attempt_number')->comment('同一任务中的尝试序号');
            $table->enum('status', ['processing', 'succeeded', 'failed'])->comment('本次执行状态');
            $table->string('provider', 100)->nullable()->comment('实际调用的供应商标识');
            $table->string('model', 150)->nullable()->comment('实际调用的模型标识');
            $table->timestamp('started_at')->comment('本次执行开始时间');
            $table->timestamp('completed_at')->nullable()->comment('本次执行结束时间');
            $table->unsignedBigInteger('input_tokens')->nullable()->comment('输入 token 数');
            $table->unsignedBigInteger('output_tokens')->nullable()->comment('输出 token 数');
            $table->decimal('cost_amount', 14, 6)->nullable()->comment('本次执行成本；未知时为空');
            $table->char('cost_currency', 3)->nullable()->comment('成本币种');
            $table->string('error_code', 100)->nullable()->comment('稳定失败码');
            $table->timestamps();

            $table->unique(['ai_task_id', 'attempt_number'], 'ai_task_attempt_number_unique');
            $table->index(['status', 'started_at'], 'ai_task_attempt_status_started_idx');
            $table->index(['provider', 'model', 'started_at'], 'ai_task_attempt_provider_model_idx');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE ai_task_attempts
                ADD CONSTRAINT ai_task_attempts_number_positive_check
                CHECK (attempt_number > 0)'
            );
            DB::statement(
                'ALTER TABLE ai_task_attempts
                ADD CONSTRAINT ai_task_attempts_cost_check
                CHECK ((cost_amount IS NULL OR cost_amount >= 0) AND ((cost_amount IS NULL) = (cost_currency IS NULL)))'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_task_attempts');

        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->dropIndex('ai_tasks_operation_status_created_idx');
            $table->dropColumn('operation');
        });
    }
};
