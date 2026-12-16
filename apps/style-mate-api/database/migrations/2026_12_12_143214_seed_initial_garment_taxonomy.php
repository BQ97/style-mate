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
        if (DB::table('garment_taxonomy_versions')->where('status', 'published')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $now = now();
            $versionId = DB::table('garment_taxonomy_versions')->insertGetId([
                'version' => (int) DB::table('garment_taxonomy_versions')->max('version') + 1,
                'status' => 'published',
                'published_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $categories = [
                'tops' => [
                    'label' => '上衣',
                    'subcategories' => [
                        'tshirt' => 'T恤',
                        'shirt' => '衬衫',
                        'sweater' => '毛衣',
                        'hoodie' => '卫衣',
                        'vest' => '背心',
                    ],
                ],
                'bottoms' => [
                    'label' => '下装',
                    'subcategories' => [
                        'pants' => '裤子',
                        'jeans' => '牛仔裤',
                        'shorts' => '短裤',
                        'skirt' => '半身裙',
                        'leggings' => '打底裤',
                        'stockings' => '丝袜',
                    ],
                ],
                'outerwear' => [
                    'label' => '外套',
                    'subcategories' => [
                        'coat' => '大衣',
                        'jacket' => '夹克',
                        'blazer' => '西服外套',
                        'trench' => '风衣',
                        'down_jacket' => '羽绒服',
                    ],
                ],
                'dresses' => [
                    'label' => '连衣裙',
                    'subcategories' => [
                        'dress' => '连衣裙',
                        'gown' => '礼服裙',
                    ],
                ],
                'shoes' => [
                    'label' => '鞋履',
                    'subcategories' => [
                        'sneakers' => '运动鞋',
                        'leather_shoes' => '皮鞋',
                        'boots' => '靴子',
                        'sandals' => '凉鞋',
                        'heels' => '高跟鞋',
                    ],
                ],
                'accessories' => [
                    'label' => '配饰',
                    'subcategories' => [
                        'bag' => '包袋',
                        'hat' => '帽子',
                        'scarf' => '围巾',
                        'belt' => '腰带',
                        'jewelry' => '首饰',
                        'glasses' => '眼镜',
                        'watch' => '手表',
                        'socks' => '袜子',
                    ],
                ],
                'other' => [
                    'label' => '其他',
                    'subcategories' => [
                        'other' => '其他',
                    ],
                ],
            ];

            foreach (array_keys($categories) as $order => $code) {
                $categoryId = DB::table('garment_taxonomy_items')->insertGetId([
                    'taxonomy_version_id' => $versionId,
                    'type' => 'category',
                    'code' => $code,
                    'label' => $categories[$code]['label'],
                    'status' => 'active',
                    'sort_order' => $order,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $subOrder = 0;

                foreach ($categories[$code]['subcategories'] as $subCode => $subLabel) {
                    DB::table('garment_taxonomy_items')->insert([
                        'taxonomy_version_id' => $versionId,
                        'type' => 'subcategory',
                        'code' => $subCode,
                        'label' => $subLabel,
                        'parent_id' => $categoryId,
                        'status' => 'active',
                        'sort_order' => $subOrder,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $subOrder++;
                }
            }

            foreach ([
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
            ] as $type => $codes) {
                foreach ($codes as $code => $label) {
                    DB::table('garment_taxonomy_items')->insert([
                        'taxonomy_version_id' => $versionId,
                        'type' => $type,
                        'code' => $code,
                        'label' => $label,
                        'status' => 'active',
                        'sort_order' => $order++,
                        'created_at' => $now,
                        'updated_at' => $now,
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
        // Published taxonomy versions may already be referenced by business records.
    }
};
