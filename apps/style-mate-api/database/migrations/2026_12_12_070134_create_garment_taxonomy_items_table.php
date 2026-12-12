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
        Schema::create('garment_taxonomy_versions', function (Blueprint $table) {
            $table->id()->comment('衣物分类规则版本唯一标识');
            $table->unsignedInteger('version')->unique()->comment('递增的规则版本号');
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft')->comment('规则版本状态');
            $table->foreignId('created_by_manager_id')->nullable()->constrained('managers')->restrictOnDelete();
            $table->foreignId('published_by_manager_id')->nullable()->constrained('managers')->restrictOnDelete();
            $table->timestamp('published_at')->nullable()->comment('规则版本发布时间');
            $table->timestamps();

            $table->index(['status', 'version'], 'garment_taxonomy_versions_status_idx');
        });

        Schema::create('garment_taxonomy_items', function (Blueprint $table) {
            $table->id()->comment('衣物分类或标签选项唯一标识');
            $table->foreignId('taxonomy_version_id')->constrained('garment_taxonomy_versions')->restrictOnDelete();
            $table->enum('type', ['category', 'subcategory', 'color', 'pattern', 'season', 'occasion'])
                ->comment('选项类型');
            $table->string('code', 100)->comment('稳定选项编码');
            $table->string('label', 120)->comment('展示名称');
            $table->foreignId('parent_id')->nullable()->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->enum('status', ['active', 'inactive'])->default('active')->comment('选项状态');
            $table->unsignedInteger('sort_order')->default(0)->comment('同类选项排序');
            $table->timestamps();

            $table->unique(['taxonomy_version_id', 'type', 'code'], 'garment_taxonomy_version_type_code_unique');
            $table->index(['taxonomy_version_id', 'type', 'status', 'sort_order'], 'garment_taxonomy_item_version_idx');
        });

        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Garment taxonomy versions require PostgreSQL or SQLite partial indexes.');
        }

        DB::statement(
            "CREATE UNIQUE INDEX garment_taxonomy_one_published_version_idx
            ON garment_taxonomy_versions (status)
            WHERE status = 'published'"
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('garment_taxonomy_items');
        Schema::dropIfExists('garment_taxonomy_versions');
    }
};
