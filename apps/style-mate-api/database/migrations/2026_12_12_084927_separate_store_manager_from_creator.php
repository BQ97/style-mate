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
        Schema::table('stores', function (Blueprint $table) {
            $table->foreignId('manager_employee_id')->nullable()->comment('当前店长员工账号 ID')->constrained('employees')->restrictOnDelete();
            $table->foreignId('created_by_manager_id')->nullable()->comment('创建门店的管理员账号 ID')->constrained('managers')->restrictOnDelete();
        });

        DB::table('stores')->update(['manager_employee_id' => DB::raw('created_by_employee_id')]);

        Schema::table('stores', function (Blueprint $table) {
            $table->foreignId('created_by_employee_id')->nullable()->comment('原有员工创建者记录')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('stores')->whereNull('created_by_employee_id')
            ->orWhereNotNull('created_by_manager_id')
            ->orWhereNull('manager_employee_id')
            ->orWhereColumn('manager_employee_id', '!=', 'created_by_employee_id')->exists()) {
            throw new RuntimeException('无法回滚门店创建者与店长分离：已有后台创建门店或店长变更。');
        }

        Schema::table('stores', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_employee_id');
            $table->dropConstrainedForeignId('created_by_manager_id');
            $table->foreignId('created_by_employee_id')->nullable(false)->comment('创建门店的员工账号 ID')->change();
        });
    }
};
