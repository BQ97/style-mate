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
        Schema::create('service_records', function (Blueprint $table) {
            $table->id()->comment('门店服务记录唯一标识');
            $table->foreignId('store_id')->comment('服务所属门店 ID')->constrained()->restrictOnDelete();
            $table->foreignId('created_by_employee_id')->comment('创建服务记录的员工账号 ID')->constrained('employees')->restrictOnDelete();
            $table->string('customer_name', 100)->nullable()->comment('顾客姓名；匿名服务时为空');
            $table->string('customer_phone', 32)->nullable()->comment('顾客手机号；未主动提供时为空');
            $table->text('needs')->nullable()->comment('顾客需求摘要');
            $table->timestamp('created_at')->nullable()->comment('服务记录创建时间');
            $table->timestamp('updated_at')->nullable()->comment('服务记录最后更新时间');

            $table->unique(['id', 'store_id'], 'service_records_id_store_id_unique');
            $table->index(['store_id', 'created_at'], 'service_records_store_history_idx');
        });

        Schema::create('service_claim_links', function (Blueprint $table) {
            $table->id()->comment('服务领取入口唯一标识');
            $table->foreignId('service_id')->comment('关联的门店服务记录 ID')->constrained('service_records')->restrictOnDelete();
            $table->foreignId('created_by_employee_id')->comment('创建领取入口的员工账号 ID')->constrained('employees')->restrictOnDelete();
            $table->string('token_hash', 64)->unique()->comment('领取令牌的 SHA-256 十六进制摘要');
            $table->timestamp('expires_at')->comment('领取入口失效时间');
            $table->timestamp('revoked_at')->nullable()->comment('领取入口撤销时间');
            $table->timestamp('created_at')->useCurrent()->comment('领取入口创建时间');

            $table->unique(['id', 'service_id'], 'service_claim_links_id_service_id_unique');
            $table->index(['service_id', 'expires_at'], 'service_claim_links_service_expiry_idx');
        });

        Schema::create('service_claims', function (Blueprint $table) {
            $table->id()->comment('服务领取记录唯一标识');
            $table->foreignId('service_id')->unique()->comment('被领取的服务记录 ID；每项服务最多领取一次')->constrained('service_records')->restrictOnDelete();
            $table->unsignedBigInteger('claim_link_id')->comment('本次领取使用的入口 ID');
            $table->foreignId('customer_id')->comment('领取服务的消费者账号 ID')->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent()->comment('领取时间');

            $table->unique(['id', 'customer_id'], 'service_claims_id_customer_id_unique');
            $table->foreign(['claim_link_id', 'service_id'], 'service_claims_link_service_fk')
                ->references(['id', 'service_id'])
                ->on('service_claim_links')
                ->restrictOnDelete();
            $table->index(['customer_id', 'created_at'], 'service_claims_customer_history_idx');
        });

        Schema::create('outfits', function (Blueprint $table) {
            $table->id()->comment('搭配方案唯一标识');
            $table->foreignId('store_id')->nullable()->comment('所属门店 ID；消费者方案为空')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->comment('方案所属消费者账号 ID；门店方案为空')->constrained()->restrictOnDelete();
            $table->foreignId('created_by_employee_id')->nullable()->comment('创建方案的员工账号 ID')->constrained('employees')->restrictOnDelete();
            $table->foreignId('created_by_customer_id')->nullable()->comment('创建方案的消费者账号 ID')->constrained('customers')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->comment('关联的门店服务记录 ID；草稿或个人方案为空');
            $table->enum('status', ['draft', 'saved'])->comment('搭配方案状态');
            $table->string('title', 200)->nullable()->comment('搭配方案标题');
            $table->json('conditions')->default('{}')->comment('生成搭配时使用的条件');
            $table->text('description')->nullable()->comment('搭配说明');
            $table->foreignId('claim_id')->nullable()->comment('关联的消费者领取记录 ID；未领取时为空');
            $table->timestamp('deleted_at')->nullable()->comment('软删除时间');
            $table->timestamp('created_at')->nullable()->comment('方案创建时间');
            $table->timestamp('updated_at')->nullable()->comment('方案最后更新时间');

            $table->foreign(['service_id', 'store_id'], 'outfits_service_store_fk')
                ->references(['id', 'store_id'])
                ->on('service_records')
                ->restrictOnDelete();
            $table->foreign(['claim_id', 'customer_id'], 'outfits_claim_customer_fk')
                ->references(['id', 'customer_id'])
                ->on('service_claims')
                ->restrictOnDelete();

            $table->index(['store_id', 'status', 'created_at'], 'outfits_store_history_idx');
            $table->index(['customer_id', 'status', 'created_at'], 'outfits_customer_history_idx');
            $table->index('service_id', 'outfits_service_id_idx');
            $table->index('claim_id', 'outfits_claim_id_idx');
        });

        Schema::create('outfit_items', function (Blueprint $table) {
            $table->id()->comment('搭配单品记录唯一标识');
            $table->foreignId('outfit_id')->comment('所属搭配方案 ID')->constrained()->cascadeOnDelete();
            $table->foreignId('garment_id')->nullable()->comment('来源衣物 ID；衣物删除后为空')->constrained()->nullOnDelete();
            $table->json('item_snapshot')->comment('单品展示快照，保留历史信息');
            $table->unsignedInteger('position')->comment('单品在方案中的排序位置');

            $table->unique(['outfit_id', 'position'], 'outfit_items_outfit_position_unique');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE outfits
                ADD CONSTRAINT outfits_owner_creator_check
                CHECK (
                    (store_id IS NOT NULL
                        AND customer_id IS NULL
                        AND created_by_employee_id IS NOT NULL
                        AND created_by_customer_id IS NULL)
                    OR
                    (store_id IS NULL
                        AND customer_id IS NOT NULL
                        AND created_by_employee_id IS NULL
                        AND created_by_customer_id = customer_id)
                )'
            );
            DB::statement(
                "ALTER TABLE outfits
                ADD CONSTRAINT outfits_saved_store_service_check
                CHECK (store_id IS NULL OR status <> 'saved' OR service_id IS NOT NULL)"
            );
            DB::statement(
                'ALTER TABLE outfits
                ADD CONSTRAINT outfits_claim_customer_check
                CHECK (claim_id IS NULL OR customer_id IS NOT NULL)'
            );
            DB::statement(
                'ALTER TABLE outfit_items
                ADD CONSTRAINT outfit_items_position_nonnegative_check
                CHECK (position >= 0)'
            );
            DB::statement(
                "ALTER TABLE outfits
                ADD CONSTRAINT outfits_conditions_object_check
                CHECK (json_typeof(conditions) = 'object')"
            );
            DB::statement(
                "ALTER TABLE outfit_items
                ADD CONSTRAINT outfit_items_snapshot_object_check
                CHECK (json_typeof(item_snapshot) = 'object')"
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('outfit_items');
        Schema::dropIfExists('outfits');
        Schema::dropIfExists('service_claims');
        Schema::dropIfExists('service_claim_links');
        Schema::dropIfExists('service_records');
    }
};
