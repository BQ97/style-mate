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
        Schema::rename('garment_taxonomy_items', 'garment_taxonomy_version_items');

        Schema::create('garment_taxonomy_items', function (Blueprint $table) {
            $table->id()->comment('稳定分类或标签选项唯一标识');
            $table->enum('type', ['category', 'subcategory', 'color', 'pattern', 'season', 'occasion'])->comment('选项类型');
            $table->string('code', 100)->comment('稳定选项编码');
            $table->string('label', 120)->comment('展示名称');
            $table->foreignId('parent_id')->nullable()->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->enum('status', ['active', 'inactive'])->default('active')->comment('选项状态');
            $table->unsignedInteger('sort_order')->default(0)->comment('同类选项排序');
            $table->timestamps();

            $table->unique(['type', 'code'], 'garment_taxonomy_type_code_unique');
            $table->index(['type', 'status', 'sort_order'], 'garment_taxonomy_item_type_status_idx');
        });

        Schema::table('garment_taxonomy_version_items', function (Blueprint $table) {
            $table->unsignedBigInteger('taxonomy_item_id')->nullable()->after('id');
        });

        DB::transaction(function (): void {
            $versionItems = DB::table('garment_taxonomy_version_items')
                ->orderBy('taxonomy_version_id')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            $stableIds = [];

            foreach ($versionItems as $versionItem) {
                $key = $versionItem->type.'|'.$versionItem->code;
                $stableId = $stableIds[$key] ?? null;

                if ($stableId === null) {
                    $now = now();
                    $stableId = DB::table('garment_taxonomy_items')->insertGetId([
                        'type' => $versionItem->type,
                        'code' => $versionItem->code,
                        'label' => $versionItem->label,
                        'status' => $versionItem->status,
                        'sort_order' => $versionItem->sort_order,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $stableIds[$key] = $stableId;
                } else {
                    DB::table('garment_taxonomy_items')->where('id', $stableId)->update([
                        'label' => $versionItem->label,
                        'status' => $versionItem->status,
                        'sort_order' => $versionItem->sort_order,
                        'updated_at' => now(),
                    ]);
                }

                DB::table('garment_taxonomy_version_items')->where('id', $versionItem->id)->update([
                    'taxonomy_item_id' => $stableId,
                ]);
            }

            $versionItemsById = $versionItems->keyBy('id');

            foreach ($versionItems as $versionItem) {
                if ($versionItem->type !== 'subcategory' || $versionItem->parent_id === null) {
                    continue;
                }

                $parent = $versionItemsById->get($versionItem->parent_id);

                if ($parent === null) {
                    continue;
                }

                $stableId = $stableIds[$versionItem->type.'|'.$versionItem->code] ?? null;
                $parentStableId = $stableIds[$parent->type.'|'.$parent->code] ?? null;

                if ($stableId !== null && $parentStableId !== null) {
                    DB::table('garment_taxonomy_items')->where('id', $stableId)->update([
                        'parent_id' => $parentStableId,
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('garment_taxonomy_version_items', function (Blueprint $table) {
            $table->dropColumn('taxonomy_item_id');
        });

        Schema::dropIfExists('garment_taxonomy_items');
        Schema::rename('garment_taxonomy_version_items', 'garment_taxonomy_items');
    }
};
