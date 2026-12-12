<?php

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('store manager migration preserves legacy associations and refuses a destructive rollback', function () {
    $previous = DB::getDefaultConnection();
    config(['database.connections.legacy_store_test' => [
        'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
    ]]);
    DB::setDefaultConnection('legacy_store_test');

    try {
        Schema::create('employees', fn (Blueprint $table) => $table->id());
        Schema::create('managers', fn (Blueprint $table) => $table->id());
        $legacy = require database_path('migrations/2026_12_09_040330_create_store_membership_tables.php');
        $legacy->up();
        $status = require database_path('migrations/2026_12_12_070132_add_status_to_stores_table.php');
        $status->up();
        Schema::create('legacy_garments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->restrictOnDelete();
        });
        DB::table('employees')->insert([['id' => 1], ['id' => 2]]);
        DB::table('managers')->insert(['id' => 1]);
        DB::table('stores')->insert(['id' => 1, 'name' => '旧门店', 'created_by_employee_id' => 1]);
        DB::table('store_memberships')->insert(['id' => 1, 'store_id' => 1, 'employee_id' => 1, 'name' => '员工', 'status' => 'active']);
        DB::table('legacy_garments')->insert(['id' => 1, 'store_id' => 1]);

        $migration = require database_path('migrations/2026_12_12_084927_separate_store_manager_from_creator.php');
        $migration->up();

        $store = DB::table('stores')->where('id', 1)->first();
        expect($store->created_by_employee_id)->toBe(1)
            ->and($store->manager_employee_id)->toBe(1)
            ->and($store->created_by_manager_id)->toBeNull()
            ->and(DB::table('store_memberships')->where('store_id', 1)->count())->toBe(1)
            ->and(DB::table('legacy_garments')->where('store_id', 1)->count())->toBe(1)
            ->and(DB::select('PRAGMA foreign_key_check'))->toBe([]);

        $migration->down();
        expect(Schema::hasColumn('stores', 'manager_employee_id'))->toBeFalse()
            ->and(DB::table('store_memberships')->where('store_id', 1)->count())->toBe(1)
            ->and(DB::table('legacy_garments')->where('store_id', 1)->count())->toBe(1)
            ->and(DB::select('PRAGMA foreign_key_check'))->toBe([]);
        $migration->up();
        DB::table('stores')->where('id', 1)->update(['manager_employee_id' => 2]);
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
        expect(DB::table('stores')->where('id', 1)->value('created_by_employee_id'))->toBe(1);
        DB::table('stores')->where('id', 1)->update(['manager_employee_id' => 1]);
        DB::table('stores')->insert(['id' => 2, 'name' => '后台门店', 'created_by_manager_id' => 1]);
        expect(DB::table('stores')->where('id', 2)->value('created_by_employee_id'))->toBeNull();
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
        expect(fn () => DB::table('stores')->insert(['name' => '无效创建者', 'created_by_employee_id' => 999]))
            ->toThrow(QueryException::class);
        expect(fn () => DB::table('stores')->insert(['name' => '无效店长', 'manager_employee_id' => 999]))
            ->toThrow(QueryException::class);
    } finally {
        DB::setDefaultConnection($previous);
        DB::purge('legacy_store_test');
    }
});
