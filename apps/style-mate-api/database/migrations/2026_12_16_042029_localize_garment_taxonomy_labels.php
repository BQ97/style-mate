<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $labels = [
            'category' => [
                'tops' => '上衣',
                'bottoms' => '下装',
                'outerwear' => '外套',
                'dresses' => '连衣裙',
                'shoes' => '鞋履',
                'accessories' => '配饰',
                'other' => '其他',
            ],
            'subcategory' => [
                'tshirt' => 'T恤',
                'shirt' => '衬衫',
                'sweater' => '毛衣',
                'hoodie' => '卫衣',
                'vest' => '背心',
                'pants' => '裤子',
                'jeans' => '牛仔裤',
                'shorts' => '短裤',
                'skirt' => '半身裙',
                'leggings' => '打底裤',
                'stockings' => '丝袜',
                'coat' => '大衣',
                'jacket' => '夹克',
                'blazer' => '西服外套',
                'trench' => '风衣',
                'down_jacket' => '羽绒服',
                'dress' => '连衣裙',
                'gown' => '礼服裙',
                'sneakers' => '运动鞋',
                'leather_shoes' => '皮鞋',
                'boots' => '靴子',
                'sandals' => '凉鞋',
                'heels' => '高跟鞋',
                'bag' => '包袋',
                'hat' => '帽子',
                'scarf' => '围巾',
                'belt' => '腰带',
                'jewelry' => '首饰',
                'glasses' => '眼镜',
                'watch' => '手表',
                'socks' => '袜子',
                'other' => '其他',
            ],
            'color' => [
                'black' => '黑色',
                'white' => '白色',
                'gray' => '灰色',
                'red' => '红色',
                'orange' => '橙色',
                'yellow' => '黄色',
                'green' => '绿色',
                'blue' => '蓝色',
                'purple' => '紫色',
                'pink' => '粉色',
                'brown' => '棕色',
                'beige' => '米色',
                'other' => '其他',
            ],
            'pattern' => [
                'solid' => '纯色',
                'striped' => '条纹',
                'plaid' => '格纹',
                'polka_dot' => '波点',
                'floral' => '花卉',
                'geometric' => '几何',
                'animal' => '动物纹',
                'logo' => '字母标',
                'other' => '其他',
            ],
            'season' => [
                'spring' => '春季',
                'summer' => '夏季',
                'autumn' => '秋季',
                'winter' => '冬季',
            ],
            'occasion' => [
                'daily' => '日常',
                'work' => '通勤',
                'formal' => '正式',
                'sport' => '运动',
                'outdoor' => '户外',
                'travel' => '旅行',
                'party' => '聚会',
                'home' => '居家',
                'other' => '其他',
            ],
        ];

        $subcategories = [
            'tops' => [
                'tshirt' => 'T恤',
                'shirt' => '衬衫',
                'sweater' => '毛衣',
                'hoodie' => '卫衣',
                'vest' => '背心',
            ],
            'bottoms' => [
                'pants' => '裤子',
                'jeans' => '牛仔裤',
                'shorts' => '短裤',
                'skirt' => '半身裙',
                'leggings' => '打底裤',
                'stockings' => '丝袜',
            ],
            'outerwear' => [
                'coat' => '大衣',
                'jacket' => '夹克',
                'blazer' => '西服外套',
                'trench' => '风衣',
                'down_jacket' => '羽绒服',
            ],
            'dresses' => [
                'dress' => '连衣裙',
                'gown' => '礼服裙',
            ],
            'shoes' => [
                'sneakers' => '运动鞋',
                'leather_shoes' => '皮鞋',
                'boots' => '靴子',
                'sandals' => '凉鞋',
                'heels' => '高跟鞋',
            ],
            'accessories' => [
                'bag' => '包袋',
                'hat' => '帽子',
                'scarf' => '围巾',
                'belt' => '腰带',
                'jewelry' => '首饰',
                'glasses' => '眼镜',
                'watch' => '手表',
                'socks' => '袜子',
            ],
            'other' => [
                'other' => '其他',
            ],
        ];

        DB::transaction(function () use ($labels, $subcategories): void {
            $now = now();
            $changed = false;

            foreach ($labels as $type => $items) {
                foreach ($items as $code => $label) {
                    $affected = DB::table('garment_taxonomy_items')
                        ->where('type', $type)
                        ->where('code', $code)
                        ->where('label', '!=', $label)
                        ->update(['label' => $label, 'updated_at' => $now]);
                    $changed = $changed || $affected > 0;
                }
            }

            $categoryIds = DB::table('garment_taxonomy_items')
                ->where('type', 'category')
                ->pluck('id', 'code');

            foreach ($subcategories as $categoryCode => $items) {
                $parentId = $categoryIds[$categoryCode] ?? null;

                if ($parentId === null) {
                    continue;
                }

                foreach ($items as $code => $label) {
                    $existing = DB::table('garment_taxonomy_items')
                        ->where('type', 'subcategory')
                        ->where('code', $code)
                        ->first();

                    if ($existing === null) {
                        DB::table('garment_taxonomy_items')->insert([
                            'type' => 'subcategory',
                            'code' => $code,
                            'label' => $label,
                            'parent_id' => $parentId,
                            'status' => 'active',
                            'sort_order' => 0,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $changed = true;

                        continue;
                    }

                    $affected = DB::table('garment_taxonomy_items')
                        ->where('id', $existing->id)
                        ->where(function ($query) use ($label, $parentId): void {
                            $query->where('label', '!=', $label)
                                ->orWhere('parent_id', '!=', $parentId)
                                ->orWhereNull('parent_id');
                        })
                        ->update([
                            'label' => $label,
                            'parent_id' => $parentId,
                            'updated_at' => $now,
                        ]);
                    $changed = $changed || $affected > 0;
                }
            }

            if (! $changed) {
                return;
            }

            $current = DB::table('garment_taxonomy_versions')
                ->where('status', 'published')
                ->lockForUpdate()
                ->first();

            if ($current !== null) {
                DB::table('garment_taxonomy_versions')->where('id', $current->id)->update([
                    'status' => 'archived',
                    'updated_at' => $now,
                ]);
            }

            $versionId = DB::table('garment_taxonomy_versions')->insertGetId([
                'version' => (int) DB::table('garment_taxonomy_versions')->max('version') + 1,
                'status' => 'published',
                'published_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $stableItems = DB::table('garment_taxonomy_items')->get();
            $versionItemIds = [];

            foreach ($stableItems->where('type', '!=', 'subcategory') as $item) {
                $versionItemIds[$item->id] = DB::table('garment_taxonomy_version_items')->insertGetId([
                    'taxonomy_item_id' => $item->id,
                    'taxonomy_version_id' => $versionId,
                    'type' => $item->type,
                    'code' => $item->code,
                    'label' => $item->label,
                    'parent_id' => null,
                    'status' => $item->status,
                    'sort_order' => $item->sort_order,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($stableItems->where('type', 'subcategory') as $item) {
                DB::table('garment_taxonomy_version_items')->insert([
                    'taxonomy_item_id' => $item->id,
                    'taxonomy_version_id' => $versionId,
                    'type' => $item->type,
                    'code' => $item->code,
                    'label' => $item->label,
                    'parent_id' => $versionItemIds[$item->parent_id] ?? null,
                    'status' => $item->status,
                    'sort_order' => $item->sort_order,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }, attempts: 3);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Localized labels and newly published snapshots are business data.
    }
};
