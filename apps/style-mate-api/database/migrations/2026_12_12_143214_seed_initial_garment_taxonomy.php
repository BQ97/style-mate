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

            foreach (['tops', 'bottoms', 'outerwear', 'dresses', 'shoes', 'accessories', 'other'] as $order => $code) {
                DB::table('garment_taxonomy_items')->insert([
                    'taxonomy_version_id' => $versionId,
                    'type' => 'category',
                    'code' => $code,
                    'label' => $code,
                    'status' => 'active',
                    'sort_order' => $order,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ([
                'color' => ['black', 'white', 'gray', 'red', 'orange', 'yellow', 'green', 'blue', 'purple', 'pink', 'brown', 'beige', 'other'],
                'pattern' => ['solid', 'striped', 'plaid', 'polka_dot', 'floral', 'geometric', 'animal', 'logo', 'other'],
                'season' => ['spring', 'summer', 'autumn', 'winter'],
                'occasion' => ['daily', 'work', 'formal', 'sport', 'outdoor', 'travel', 'party', 'home', 'other'],
            ] as $type => $codes) {
                foreach ($codes as $order => $code) {
                    DB::table('garment_taxonomy_items')->insert([
                        'taxonomy_version_id' => $versionId,
                        'type' => $type,
                        'code' => $code,
                        'label' => $code,
                        'status' => 'active',
                        'sort_order' => $order,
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
