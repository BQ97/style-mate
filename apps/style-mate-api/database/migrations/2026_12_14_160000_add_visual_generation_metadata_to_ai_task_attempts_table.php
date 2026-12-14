<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_task_attempts', function (Blueprint $table) {
            $table->string('image_mode', 20)->nullable()->comment('图像拼接或多图输入模式');
            $table->string('template_version', 100)->nullable()->comment('视觉提示词模板版本');
            $table->json('inference_parameters')->nullable()->comment('视觉推理参数快照');
        });
    }

    public function down(): void
    {
        Schema::table('ai_task_attempts', function (Blueprint $table) {
            $table->dropColumn(['image_mode', 'template_version', 'inference_parameters']);
        });
    }
};
