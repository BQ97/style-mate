<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('adding the storage disk preserves assets in an already migrated sqlite table', function () {
    $previousConnection = DB::getDefaultConnection();
    config()->set('database.connections.privacy107_upgrade', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]);
    DB::purge('privacy107_upgrade');
    DB::setDefaultConnection('privacy107_upgrade');

    try {
        Schema::create('private_media_assets', function (Blueprint $table): void {
            $table->id();
            $table->string('file_ref', 512)->unique();
            $table->string('owner_type', 50);
            $table->unsignedBigInteger('owner_id');
            $table->string('purpose', 50);
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedBigInteger('source_task_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        DB::table('private_media_assets')->insert([
            'file_ref' => 'customers/7/garment/12345678-1234-1234-1234-123456789abc.png',
            'owner_type' => 'customers',
            'owner_id' => 7,
            'purpose' => 'garment',
        ]);
        $migration = require database_path('migrations/2026_12_12_091118_add_storage_disk_to_private_media_assets_table.php');

        $migration->up();

        expect(Schema::hasColumn('private_media_assets', 'storage_disk'))->toBeTrue()
            ->and(DB::table('private_media_assets')->value('storage_disk'))->toBeNull()
            ->and(DB::table('private_media_assets')->value('owner_id'))->toBe(7);
    } finally {
        DB::setDefaultConnection($previousConnection);
        DB::purge('privacy107_upgrade');
    }
});

test('dropping the registration table preserves other tables and rollback restores its schema', function () {
    $previousConnection = DB::getDefaultConnection();
    config()->set('database.connections.privacy107_drop', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]);
    DB::purge('privacy107_drop');
    DB::setDefaultConnection('privacy107_drop');

    try {
        Schema::create('ai_tasks', fn (Blueprint $table) => $table->id());
        $create = require database_path('migrations/2026_12_12_070211_create_private_media_assets_table.php');
        $addDisk = require database_path('migrations/2026_12_12_091118_add_storage_disk_to_private_media_assets_table.php');
        $drop = require database_path('migrations/2026_12_12_124533_drop_private_media_assets_table.php');
        $create->up();
        $addDisk->up();
        DB::table('private_media_assets')->insert([
            'file_ref' => 'image.png', 'owner_type' => 'customers', 'owner_id' => 7, 'purpose' => 'garment',
        ]);

        $drop->up();
        expect(Schema::hasTable('private_media_assets'))->toBeFalse()
            ->and(Schema::hasTable('ai_tasks'))->toBeTrue();

        $drop->down();
        expect(Schema::hasColumn('private_media_assets', 'storage_disk'))->toBeTrue()
            ->and(DB::table('private_media_assets')->count())->toBe(0);
    } finally {
        DB::setDefaultConnection($previousConnection);
        DB::purge('privacy107_drop');
    }
});
