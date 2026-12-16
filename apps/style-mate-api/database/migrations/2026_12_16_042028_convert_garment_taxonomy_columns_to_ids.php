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
        Schema::table('garments', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->foreignId('color_id')->nullable()->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->foreignId('secondary_color_id')->nullable()->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->foreignId('pattern_id')->nullable()->constrained('garment_taxonomy_items')->restrictOnDelete();
        });

        Schema::create('garment_season', function (Blueprint $table) {
            $table->foreignId('garment_id')->constrained('garments')->cascadeOnDelete();
            $table->foreignId('taxonomy_item_id')->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->unique(['garment_id', 'taxonomy_item_id']);
        });

        Schema::create('garment_occasion', function (Blueprint $table) {
            $table->foreignId('garment_id')->constrained('garments')->cascadeOnDelete();
            $table->foreignId('taxonomy_item_id')->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->unique(['garment_id', 'taxonomy_item_id']);
        });

        Schema::create('customer_preference_occasions', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained('customer_style_preferences', 'customer_id')->cascadeOnDelete();
            $table->foreignId('taxonomy_item_id')->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->unique(['customer_id', 'taxonomy_item_id']);
        });

        Schema::create('customer_preference_preferred_colors', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained('customer_style_preferences', 'customer_id')->cascadeOnDelete();
            $table->foreignId('taxonomy_item_id')->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->unique(['customer_id', 'taxonomy_item_id']);
        });

        Schema::create('customer_preference_avoided_colors', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained('customer_style_preferences', 'customer_id')->cascadeOnDelete();
            $table->foreignId('taxonomy_item_id')->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->unique(['customer_id', 'taxonomy_item_id']);
        });

        Schema::create('customer_preference_seasons', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained('customer_style_preferences', 'customer_id')->cascadeOnDelete();
            $table->foreignId('taxonomy_item_id')->constrained('garment_taxonomy_items')->restrictOnDelete();
            $table->unique(['customer_id', 'taxonomy_item_id']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE garments DROP CONSTRAINT IF EXISTS garments_seasons_array_check');
            DB::statement('ALTER TABLE garments DROP CONSTRAINT IF EXISTS garments_occasions_array_check');
            DB::statement('ALTER TABLE customer_style_preferences DROP CONSTRAINT IF EXISTS customer_style_preferences_arrays_check');
            DB::statement('ALTER TABLE customer_style_preferences ADD CONSTRAINT customer_style_preferences_styles_array_check CHECK (json_typeof(styles) = \'array\' AND json_typeof(size_preferences) = \'array\')');
        }

        DB::transaction(function (): void {
            $items = DB::table('garment_taxonomy_items')->get(['id', 'type', 'code']);
            $idsByKey = [];

            foreach ($items as $item) {
                $idsByKey[$item->type.'|'.$item->code] = $item->id;
            }

            foreach (DB::table('garments')->get() as $garment) {
                DB::table('garments')->where('id', $garment->id)->update([
                    'category_id' => $idsByKey['category|'.$garment->category] ?? null,
                    'subcategory_id' => $garment->subcategory === null ? null : ($idsByKey['subcategory|'.$garment->subcategory] ?? null),
                    'color_id' => $garment->color === null ? null : ($idsByKey['color|'.$garment->color] ?? null),
                    'secondary_color_id' => $garment->secondary_color === null ? null : ($idsByKey['color|'.$garment->secondary_color] ?? null),
                    'pattern_id' => $garment->pattern === null ? null : ($idsByKey['pattern|'.$garment->pattern] ?? null),
                ]);

                foreach ($this->decodeCodes($garment->seasons) as $code) {
                    $this->insertPivot('garment_season', 'garment_id', $garment->id, $idsByKey['season|'.$code] ?? null);
                }

                foreach ($this->decodeCodes($garment->occasions) as $code) {
                    $this->insertPivot('garment_occasion', 'garment_id', $garment->id, $idsByKey['occasion|'.$code] ?? null);
                }
            }

            foreach (DB::table('customer_style_preferences')->get() as $preference) {
                foreach ($this->decodeCodes($preference->occasions) as $code) {
                    $this->insertPivot('customer_preference_occasions', 'customer_id', $preference->customer_id, $idsByKey['occasion|'.$code] ?? null);
                }

                foreach ($this->decodeCodes($preference->preferred_colors) as $code) {
                    $this->insertPivot('customer_preference_preferred_colors', 'customer_id', $preference->customer_id, $idsByKey['color|'.$code] ?? null);
                }

                foreach ($this->decodeCodes($preference->avoided_colors) as $code) {
                    $this->insertPivot('customer_preference_avoided_colors', 'customer_id', $preference->customer_id, $idsByKey['color|'.$code] ?? null);
                }

                foreach ($this->decodeCodes($preference->seasons) as $code) {
                    $this->insertPivot('customer_preference_seasons', 'customer_id', $preference->customer_id, $idsByKey['season|'.$code] ?? null);
                }
            }
        });

        Schema::table('garments', function (Blueprint $table) {
            $table->dropColumn(['category', 'subcategory', 'color', 'secondary_color', 'pattern', 'seasons', 'occasions']);
        });

        Schema::table('customer_style_preferences', function (Blueprint $table) {
            $table->dropColumn(['occasions', 'preferred_colors', 'avoided_colors', 'seasons']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('garments', function (Blueprint $table) {
            $table->string('category', 50)->nullable();
            $table->string('subcategory', 100)->nullable();
            $table->string('color', 50)->nullable();
            $table->string('secondary_color', 50)->nullable();
            $table->string('pattern', 100)->nullable();
            $table->json('seasons')->default('[]');
            $table->json('occasions')->default('[]');
        });

        Schema::table('customer_style_preferences', function (Blueprint $table) {
            $table->json('occasions')->default('[]');
            $table->json('preferred_colors')->default('[]');
            $table->json('avoided_colors')->default('[]');
            $table->json('seasons')->default('[]');
        });

        DB::transaction(function (): void {
            $items = DB::table('garment_taxonomy_items')->get(['id', 'type', 'code'])->keyBy('id');

            foreach (DB::table('garments')->get() as $garment) {
                DB::table('garments')->where('id', $garment->id)->update([
                    'category' => $items->get($garment->category_id)?->code,
                    'subcategory' => $items->get($garment->subcategory_id)?->code,
                    'color' => $items->get($garment->color_id)?->code,
                    'secondary_color' => $items->get($garment->secondary_color_id)?->code,
                    'pattern' => $items->get($garment->pattern_id)?->code,
                    'seasons' => DB::table('garment_season')->join('garment_taxonomy_items', 'garment_taxonomy_items.id', '=', 'garment_season.taxonomy_item_id')
                        ->where('garment_id', $garment->id)->pluck('code')->values()->all(),
                    'occasions' => DB::table('garment_occasion')->join('garment_taxonomy_items', 'garment_taxonomy_items.id', '=', 'garment_occasion.taxonomy_item_id')
                        ->where('garment_id', $garment->id)->pluck('code')->values()->all(),
                ]);
            }

            foreach (DB::table('customer_style_preferences')->get() as $preference) {
                $codes = fn (string $table): array => DB::table($table)->join('garment_taxonomy_items', 'garment_taxonomy_items.id', '=', $table.'.taxonomy_item_id')
                    ->where('customer_id', $preference->customer_id)->pluck('code')->values()->all();

                DB::table('customer_style_preferences')->where('customer_id', $preference->customer_id)->update([
                    'occasions' => $codes('customer_preference_occasions'),
                    'preferred_colors' => $codes('customer_preference_preferred_colors'),
                    'avoided_colors' => $codes('customer_preference_avoided_colors'),
                    'seasons' => $codes('customer_preference_seasons'),
                ]);
            }
        });

        Schema::dropIfExists('customer_preference_seasons');
        Schema::dropIfExists('customer_preference_avoided_colors');
        Schema::dropIfExists('customer_preference_preferred_colors');
        Schema::dropIfExists('customer_preference_occasions');
        Schema::dropIfExists('garment_occasion');
        Schema::dropIfExists('garment_season');

        Schema::table('garments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->dropConstrainedForeignId('subcategory_id');
            $table->dropConstrainedForeignId('color_id');
            $table->dropConstrainedForeignId('secondary_color_id');
            $table->dropConstrainedForeignId('pattern_id');
        });
    }

    /**
     * @return list<string>
     */
    private function decodeCodes(mixed $value): array
    {
        if (! is_string($value)) {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    private function insertPivot(string $table, string $ownerColumn, int $ownerId, mixed $taxonomyItemId): void
    {
        if ($taxonomyItemId === null) {
            return;
        }

        DB::table($table)->insertOrIgnore([
            $ownerColumn => $ownerId,
            'taxonomy_item_id' => $taxonomyItemId,
        ]);
    }
};
