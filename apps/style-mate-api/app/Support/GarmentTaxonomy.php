<?php

namespace App\Support;

use App\Models\AiTask;
use App\Models\Garment;
use Illuminate\Support\Facades\DB;

class GarmentTaxonomy
{
    /**
     * @return array<string, mixed>
     */
    public function codes(?int $versionId = null): array
    {
        $version = $this->version($versionId);

        if ($version === null) {
            return [];
        }

        $items = DB::table('garment_taxonomy_items')
            ->where('taxonomy_version_id', $version->id)
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'type', 'code', 'parent_id']);

        $categories = $items->where('type', 'category')->keyBy('id');
        $codes = [
            'category' => $items->where('type', 'category')->pluck('code')->all(),
            'subcategory' => [],
            'color' => $items->where('type', 'color')->pluck('code')->all(),
            'pattern' => $items->where('type', 'pattern')->pluck('code')->all(),
            'season' => $items->where('type', 'season')->pluck('code')->all(),
            'occasion' => $items->where('type', 'occasion')->pluck('code')->all(),
        ];

        foreach ($items->where('type', 'subcategory') as $item) {
            $parentCode = $categories->get($item->parent_id)?->code;

            if ($parentCode !== null) {
                $codes['subcategory'][$parentCode][] = $item->code;
            }
        }

        return $codes;
    }

    public function publishedVersionId(): ?int
    {
        $version = $this->version();

        return $version === null ? null : (int) $version->id;
    }

    /**
     * @return array<int, string>
     */
    public function validationRule(string $type, ?string $category = null, ?int $versionId = null): array
    {
        $codes = $this->codes($versionId);
        $values = $type === 'subcategory'
            ? ($codes['subcategory'][$category] ?? [])
            : ($codes[$type] ?? []);

        return $values === [] ? [] : ['in:'.implode(',', $values)];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function present(?int $versionId = null): ?array
    {
        $version = $this->version($versionId);

        if ($version === null) {
            return null;
        }

        $items = DB::table('garment_taxonomy_items')
            ->where('taxonomy_version_id', $version->id)
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $categories = $items->where('type', 'category');

        return [
            'version' => [
                'id' => $version->id,
                'number' => $version->version,
                'published_at' => $version->published_at,
            ],
            'categories' => $categories->map(fn (object $category): array => [
                'code' => $category->code,
                'label' => $category->label,
                'sort_order' => $category->sort_order,
                'subcategories' => $items->where('type', 'subcategory')->where('parent_id', $category->id)
                    ->map(fn (object $subcategory): array => [
                        'code' => $subcategory->code,
                        'label' => $subcategory->label,
                        'sort_order' => $subcategory->sort_order,
                    ])->values()->all(),
            ])->values()->all(),
            ...collect(['color', 'pattern', 'season', 'occasion'])->mapWithKeys(fn (string $type): array => [
                $type.'s' => $items->where('type', $type)->map(fn (object $item): array => [
                    'code' => $item->code,
                    'label' => $item->label,
                    'sort_order' => $item->sort_order,
                ])->values()->all(),
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function acceptsGarmentAttributes(array $attributes, ?int $versionId = null): bool
    {
        $codes = $this->codes($versionId);
        $category = $attributes['category'] ?? null;

        if (! is_string($category) || ! in_array($category, $codes['category'], true)) {
            return false;
        }

        foreach (['color' => 'color', 'secondary_color' => 'color', 'pattern' => 'pattern'] as $field => $type) {
            $value = $attributes[$field] ?? null;

            if ($value !== null && ! in_array($value, $codes[$type], true)) {
                return false;
            }
        }

        $subcategory = $attributes['subcategory'] ?? null;
        $allowedSubcategories = $codes['subcategory'][$category] ?? [];

        if ($subcategory !== null && $allowedSubcategories !== [] && ! in_array($subcategory, $allowedSubcategories, true)) {
            return false;
        }

        foreach (['seasons' => 'season', 'occasions' => 'occasion'] as $field => $type) {
            $values = $attributes[$field] ?? [];

            if ($values === null) {
                $values = [];
            }

            if (! is_array($values) || array_diff($values, $codes[$type]) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function publish(array $rules, int $managerId, string $ipAddress): array
    {
        return DB::transaction(function () use ($rules, $managerId, $ipAddress): array {
            $current = DB::table('garment_taxonomy_versions')
                ->where('status', 'published')
                ->lockForUpdate()
                ->first();

            if ($current !== null && ($protectedOptions = $this->protectedRemovals($current->id, $rules)) !== []) {
                return [409, [
                    'message' => '仍被业务记录引用的分类选项不能移除。',
                    'protected_options' => $protectedOptions,
                ]];
            }

            $now = now();
            $version = DB::table('garment_taxonomy_versions')->insertGetId([
                'version' => (int) DB::table('garment_taxonomy_versions')->max('version') + 1,
                'status' => 'draft',
                'created_by_manager_id' => $managerId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($rules['categories'] as $order => $category) {
                $categoryId = $this->insertItem($version, 'category', $category, null, $order);

                foreach ($category['subcategories'] ?? [] as $subOrder => $subcategory) {
                    $this->insertItem($version, 'subcategory', $subcategory, $categoryId, $subOrder);
                }
            }

            foreach ([
                'colors' => 'color',
                'patterns' => 'pattern',
                'seasons' => 'season',
                'occasions' => 'occasion',
            ] as $key => $type) {
                foreach ($rules[$key] as $order => $item) {
                    $this->insertItem($version, $type, $item, null, $order);
                }
            }

            if ($current !== null) {
                DB::table('garment_taxonomy_versions')->where('id', $current->id)->update([
                    'status' => 'archived',
                    'updated_at' => $now,
                ]);
            }

            DB::table('garment_taxonomy_versions')->where('id', $version)->update([
                'status' => 'published',
                'published_by_manager_id' => $managerId,
                'published_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('admin_audit_logs')->insert([
                'manager_id' => $managerId,
                'action' => 'garment_taxonomy.publish',
                'subject_type' => 'garment_taxonomy_version',
                'subject_id' => (string) $version,
                'old_values' => json_encode(['version_id' => $current?->id], JSON_THROW_ON_ERROR),
                'new_values' => json_encode(['version_id' => $version], JSON_THROW_ON_ERROR),
                'ip_address' => $ipAddress,
                'created_at' => $now,
            ]);

            return [200, ['taxonomy' => $this->present($version)]];
        }, attempts: 3);
    }

    private function version(?int $versionId = null): ?object
    {
        $query = DB::table('garment_taxonomy_versions');

        if ($versionId !== null) {
            return $query->where('id', $versionId)->first();
        }

        return $query->where('status', 'published')->first();
    }

    /**
     * @param  array{code: string, label: string, sort_order?: int}  $item
     */
    private function insertItem(int $versionId, string $type, array $item, ?int $parentId, int $order): int
    {
        $now = now();

        return DB::table('garment_taxonomy_items')->insertGetId([
            'taxonomy_version_id' => $versionId,
            'type' => $type,
            'code' => $item['code'],
            'label' => $item['label'],
            'parent_id' => $parentId,
            'status' => 'active',
            'sort_order' => $item['sort_order'] ?? $order,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param  array<string, mixed>  $newRules
     * @return list<array{type: string, code: string}>
     */
    private function protectedRemovals(int $versionId, array $newRules): array
    {
        $incoming = [
            'category' => array_column($newRules['categories'], 'code'),
            'subcategory' => collect($newRules['categories'])->flatMap(fn (array $category): array => array_column($category['subcategories'] ?? [], 'code'))->all(),
            'color' => array_column($newRules['colors'], 'code'),
            'pattern' => array_column($newRules['patterns'], 'code'),
            'season' => array_column($newRules['seasons'], 'code'),
            'occasion' => array_column($newRules['occasions'], 'code'),
        ];
        $removed = DB::table('garment_taxonomy_items')
            ->where('taxonomy_version_id', $versionId)
            ->where('status', 'active')
            ->get(['type', 'code'])
            ->reject(fn (object $item): bool => in_array($item->code, $incoming[$item->type] ?? [], true))
            ->values();

        return $removed->filter(fn (object $item): bool => $this->isReferenced($item->type, $item->code))
            ->map(fn (object $item): array => ['type' => $item->type, 'code' => $item->code])
            ->all();
    }

    private function isReferenced(string $type, string $code): bool
    {
        $garmentFields = match ($type) {
            'category' => ['category'],
            'subcategory' => ['subcategory'],
            'color' => ['color', 'secondary_color'],
            'pattern' => ['pattern'],
            'season' => ['seasons'],
            'occasion' => ['occasions'],
            default => [],
        };
        $taskFields = match ($type) {
            'category', 'subcategory', 'color', 'pattern' => ['result->attributes->'.$type],
            'season' => ['result->attributes->seasons', 'input->seasons'],
            'occasion' => ['result->attributes->occasions', 'input->occasion', 'input->occasions'],
            default => [],
        };
        if ($type === 'color') {
            $taskFields[] = 'result->attributes->secondary_color';
            $taskFields[] = 'input->preferred_colors';
            $taskFields[] = 'input->excluded_colors';
        }

        foreach ($garmentFields as $field) {
            $query = Garment::query();
            if (in_array($field, ['seasons', 'occasions'], true)) {
                $query->whereJsonContains($field, $code);
            } else {
                $query->where($field, $code);
            }
            if ($query->exists()) {
                return true;
            }

            $snapshotQuery = DB::table('outfit_items')
                ->join('outfits', 'outfits.id', '=', 'outfit_items.outfit_id')
                ->whereNull('outfits.deleted_at');
            if (in_array($field, ['seasons', 'occasions'], true)) {
                $snapshotQuery->whereJsonContains('outfit_items.item_snapshot->'.$field, $code);
            } else {
                $snapshotQuery->where('outfit_items.item_snapshot->'.$field, $code);
            }
            if ($snapshotQuery->exists()) {
                return true;
            }
        }

        foreach ($taskFields as $field) {
            $query = AiTask::query();

            if (str_ends_with($field, '->seasons') || str_ends_with($field, '->occasions')
                || str_ends_with($field, '->preferred_colors') || str_ends_with($field, '->excluded_colors')) {
                $query->whereJsonContains($field, $code);
            } else {
                $query->where($field, $code);
            }

            if ($query->exists()) {
                return true;
            }
        }

        if ($type === 'color' || $type === 'season' || $type === 'occasion') {
            $field = match ($type) {
                'color' => ['preferred_colors', 'avoided_colors'],
                'season' => ['seasons'],
                'occasion' => ['occasions'],
            };
            foreach ($field as $preferenceField) {
                if (DB::table('customer_style_preferences')->whereJsonContains($preferenceField, $code)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
