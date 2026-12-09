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
        Schema::create('garments', function (Blueprint $table) {
            $table->id()->comment('衣物唯一标识');
            $table->foreignId('store_id')->nullable()->comment('所属门店 ID；个人衣物为空')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->comment('所属消费者账号 ID；门店衣物为空')->constrained()->restrictOnDelete();
            $table->foreignId('created_by_employee_id')->nullable()->comment('创建衣物的员工账号 ID')->constrained('employees')->restrictOnDelete();
            $table->text('image_ref')->nullable()->comment('私有存储中的图片引用');
            $table->string('category', 50)->comment('衣物类别');
            $table->string('subcategory', 100)->nullable()->comment('衣物子类别');
            $table->string('color', 50)->nullable()->comment('主要颜色');
            $table->string('secondary_color', 50)->nullable()->comment('辅助颜色');
            $table->string('pattern', 100)->nullable()->comment('衣物图案');
            $table->json('seasons')->default('[]')->comment('适用季节列表');
            $table->json('occasions')->default('[]')->comment('适用场景列表');
            $table->enum('source', ['manual', 'recognition', 'store_product'])->comment('衣物录入来源');
            $table->string('size', 50)->nullable()->comment('衣物尺码');
            $table->string('brand', 100)->nullable()->comment('衣物品牌');
            $table->decimal('price', 12, 2)->nullable()->comment('商品价格；非商品衣物可为空');
            $table->enum('sale_status', ['available', 'unavailable', 'unknown'])->nullable()->comment('商品可售状态');
            $table->text('notes')->nullable()->comment('衣物备注');
            $table->timestamp('deleted_at')->nullable()->comment('软删除时间');
            $table->timestamp('created_at')->nullable()->comment('记录创建时间');
            $table->timestamp('updated_at')->nullable()->comment('记录最后更新时间');

            $table->index(['store_id', 'deleted_at'], 'garments_store_deleted_idx');
            $table->index(['customer_id', 'deleted_at'], 'garments_customer_deleted_idx');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE garments
                ADD CONSTRAINT garments_ownership_check
                CHECK (
                    (store_id IS NOT NULL AND customer_id IS NULL AND created_by_employee_id IS NOT NULL)
                    OR
                    (store_id IS NULL AND customer_id IS NOT NULL AND created_by_employee_id IS NULL)
                )'
            );
            DB::statement(
                'ALTER TABLE garments
                ADD CONSTRAINT garments_price_nonnegative_check
                CHECK (price IS NULL OR price >= 0)'
            );
            DB::statement(
                "ALTER TABLE garments
                ADD CONSTRAINT garments_store_product_check
                CHECK (source <> 'store_product' OR store_id IS NOT NULL)"
            );
            DB::statement(
                "ALTER TABLE garments
                ADD CONSTRAINT garments_seasons_array_check
                CHECK (json_typeof(seasons) = 'array')"
            );
            DB::statement(
                "ALTER TABLE garments
                ADD CONSTRAINT garments_occasions_array_check
                CHECK (json_typeof(occasions) = 'array')"
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('garments');
    }
};
