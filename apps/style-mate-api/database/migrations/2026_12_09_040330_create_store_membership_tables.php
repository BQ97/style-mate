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
        Schema::create('stores', function (Blueprint $table) {
            $table->id()->comment('门店唯一标识');
            $table->string('name', 200)->comment('门店名称');
            $table->foreignId('created_by_employee_id')->comment('创建门店的员工账号 ID')->constrained('employees');
            $table->timestamp('created_at')->nullable()->comment('记录创建时间');
            $table->timestamp('updated_at')->nullable()->comment('记录最后更新时间');
        });

        Schema::create('store_memberships', function (Blueprint $table) {
            $table->id()->comment('门店成员关系唯一标识');
            $table->foreignId('store_id')->comment('所属门店 ID')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->comment('员工账号 ID')->constrained()->restrictOnDelete();
            $table->string('name', 100)->comment('申请或加入时填写的姓名');
            $table->enum('status', ['pending', 'active', 'rejected', 'removed'])->comment('成员关系状态');
            $table->foreignId('reviewed_by_employee_id')->nullable()->comment('审批员工账号 ID')->constrained('employees')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable()->comment('审批时间');
            $table->timestamp('created_at')->nullable()->comment('关系记录创建时间');
            $table->timestamp('updated_at')->nullable()->comment('关系记录最后更新时间');

            $table->index(['store_id', 'status'], 'store_memberships_store_status_idx');
        });

        Schema::create('store_invitations', function (Blueprint $table) {
            $table->id()->comment('门店邀请唯一标识');
            $table->foreignId('store_id')->comment('受邀加入的门店 ID')->constrained()->restrictOnDelete();
            $table->foreignId('created_by_employee_id')->comment('创建邀请的员工账号 ID')->constrained('employees')->restrictOnDelete();
            $table->string('token_hash', 64)->unique()->comment('邀请令牌的 SHA-256 十六进制摘要');
            $table->timestamp('expires_at')->comment('邀请失效时间');
            $table->timestamp('revoked_at')->nullable()->comment('邀请撤销时间');
            $table->foreignId('used_by_employee_id')->nullable()->comment('接受邀请的员工账号 ID')->constrained('employees')->restrictOnDelete();
            $table->timestamp('used_at')->nullable()->comment('邀请使用时间');
            $table->timestamp('created_at')->useCurrent()->comment('邀请创建时间');

            $table->index(['store_id', 'expires_at'], 'store_invitations_store_expiry_idx');
        });

        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Store memberships require PostgreSQL or SQLite partial indexes.');
        }

        DB::statement(
            "CREATE UNIQUE INDEX store_memberships_one_current_employee_idx
            ON store_memberships (employee_id)
            WHERE status IN ('pending', 'active')"
        );

        if ($driver === 'pgsql') {
            DB::statement(
                'ALTER TABLE store_invitations
                ADD CONSTRAINT store_invitations_used_fields_check
                CHECK ((used_by_employee_id IS NULL) = (used_at IS NULL))'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_invitations');
        Schema::dropIfExists('store_memberships');
        Schema::dropIfExists('stores');
    }
};
