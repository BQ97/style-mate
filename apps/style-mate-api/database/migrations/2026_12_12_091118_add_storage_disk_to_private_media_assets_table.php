<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('private_media_assets', function (Blueprint $table) {
            $table->string('storage_disk', 100)
                ->nullable()
                ->after('file_ref')
                ->comment('文件实际写入的私有存储磁盘；历史记录为空时不推断');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('private_media_assets', function (Blueprint $table) {
            $table->dropColumn('storage_disk');
        });
    }
};
