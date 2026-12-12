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
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id()->comment('订阅套餐目录项唯一标识');
            $table->string('code', 64)->unique()->comment('套餐稳定编码');
            $table->string('name', 100)->comment('套餐展示名称');
            $table->text('description')->nullable()->comment('套餐展示说明');
            $table->string('duration_label', 100)->comment('展示期限说明，不用于订阅计费');
            $table->json('benefits')->default('[]')->comment('套餐展示权益说明，不用于权限判定');
            $table->decimal('display_price', 12, 2)->default(0)->comment('展示价格，不触发支付');
            $table->char('currency', 3)->default('CNY')->comment('展示价格币种');
            $table->unsignedInteger('sort_order')->default(0)->comment('展示排序');
            $table->enum('status', ['draft', 'published', 'unpublished'])->default('draft')->comment('目录发布状态');
            $table->timestamp('published_at')->nullable()->comment('首次发布时间');
            $table->timestamps();

            $table->index(['status', 'sort_order'], 'subscription_plans_status_sort_idx');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE subscription_plans
                ADD CONSTRAINT subscription_plans_display_price_check
                CHECK (display_price >= 0)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
    }
};
