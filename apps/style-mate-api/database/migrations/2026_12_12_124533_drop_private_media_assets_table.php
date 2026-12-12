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
        Schema::dropIfExists('private_media_assets');
    }

    /**
     * Restore the schema only; deleted records cannot be recovered.
     */
    public function down(): void
    {
        Schema::create('private_media_assets', function (Blueprint $table): void {
            $table->id()->comment('私有媒体资源唯一标识');
            $table->string('file_ref', 512)->unique()->comment('私有存储引用，不是公开 URL');
            $table->string('storage_disk', 100)->nullable()->comment('文件实际写入的私有存储磁盘；历史记录为空时不推断');
            $table->string('owner_type', 50)->comment('资源归属类型');
            $table->unsignedBigInteger('owner_id')->comment('资源归属记录 ID');
            $table->string('purpose', 50)->comment('头像、衣物原图、本人照片或生成结果等用途');
            $table->string('mime_type', 100)->nullable()->comment('媒体 MIME 类型');
            $table->unsignedBigInteger('size_bytes')->nullable()->comment('资源大小字节数');
            $table->foreignId('source_task_id')->nullable()->constrained('ai_tasks')->restrictOnDelete();
            $table->timestamp('expires_at')->nullable()->comment('按用途计算的过期时间');
            $table->timestamp('deleted_at')->nullable()->comment('资源删除时间');
            $table->timestamps();

            $table->index(['owner_type', 'owner_id', 'purpose'], 'private_media_owner_purpose_idx');
            $table->index(['expires_at', 'deleted_at'], 'private_media_expiry_deleted_idx');
            $table->index('source_task_id', 'private_media_source_task_idx');
        });
    }
};
