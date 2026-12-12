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
        Schema::create('ai_quota_limits', function (Blueprint $table) {
            $table->id()->comment('AI 配额规则唯一标识');
            $table->string('operation', 50)->comment('适用的 AI 操作');
            $table->foreignId('store_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('window_seconds')->comment('滚动时间窗秒数');
            $table->unsignedInteger('max_requests')->nullable()->comment('时间窗内最大请求数');
            $table->decimal('max_cost_amount', 14, 6)->nullable()->comment('时间窗内最大成本');
            $table->char('cost_currency', 3)->nullable()->comment('成本限额币种');
            $table->foreignId('updated_by_manager_id')->nullable()->constrained('managers')->restrictOnDelete();
            $table->timestamps();

            $table->index(['operation', 'store_id'], 'ai_quota_operation_store_idx');
            $table->index(['operation', 'customer_id'], 'ai_quota_operation_customer_idx');
        });

        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('AI quota limits require PostgreSQL or SQLite partial indexes.');
        }

        DB::statement(
            'CREATE UNIQUE INDEX ai_quota_global_window_unique
            ON ai_quota_limits (operation, window_seconds)
            WHERE store_id IS NULL AND customer_id IS NULL'
        );
        DB::statement(
            'CREATE UNIQUE INDEX ai_quota_store_window_unique
            ON ai_quota_limits (operation, store_id, window_seconds)
            WHERE store_id IS NOT NULL'
        );
        DB::statement(
            'CREATE UNIQUE INDEX ai_quota_customer_window_unique
            ON ai_quota_limits (operation, customer_id, window_seconds)
            WHERE customer_id IS NOT NULL'
        );

        if ($driver === 'pgsql') {
            DB::statement(
                'ALTER TABLE ai_quota_limits
                ADD CONSTRAINT ai_quota_scope_check
                CHECK ((store_id IS NULL) OR (customer_id IS NULL))'
            );
            DB::statement(
                'ALTER TABLE ai_quota_limits
                ADD CONSTRAINT ai_quota_limits_check
                CHECK (window_seconds > 0 AND (max_requests IS NOT NULL OR max_cost_amount IS NOT NULL)
                    AND (max_requests IS NULL OR max_requests >= 0)
                    AND (max_cost_amount IS NULL OR max_cost_amount >= 0)
                    AND ((max_cost_amount IS NULL) = (cost_currency IS NULL)))'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_quota_limits');
    }
};
