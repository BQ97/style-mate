<?php

namespace App\Support;

use App\Models\AiTask;
use App\Models\Garment;
use App\Models\GarmentTaxonomyItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GarmentTaxonomy
{
    public const TYPES = ['category', 'subcategory', 'color', 'pattern', 'season', 'occasion'];

    public const CATEGORY_TYPES = ['category', 'subcategory'];

    public const TAG_TYPES = ['color', 'pattern', 'season', 'occasion'];

    /**
     * @return array<string, mixed>|null
     */
    public function codes(?int $versionId = null): array
    {
        $index = $this->optionIndex($versionId);

        return [
            'category' => $index['category']['codes'],
            'subcategory' => $index['subcategory']['codes'],
            'color' => $index['color']['codes'],
            'pattern' => $index['pattern']['codes'],
            'season' => $index['season']['codes'],
            'occasion' => $index['occasion']['codes'],
        ];
    }

    /**
     * 返回用于请求校验的启用选项 ID 规则，可约束二级分类所属一级分类。
     *
     * @return array<int, mixed>
     */
    public function validationRule(string $type, ?int $parentId = null): array
    {
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['type' => '未知的选项类型。']);
        }

        $rule = Rule::exists('garment_taxonomy_items', 'id')
            ->where(fn ($query) => $query->where('type', $type)->where('status', 'active'));

        if ($type === 'subcategory' && $parentId !== null) {
            $rule->where('parent_id', $parentId);
        }

        return ['integer', $rule];
    }

    public function isTopCategory(?int $categoryId): bool
    {
        if ($categoryId === null) {
            return false;
        }

        $code = DB::table('garment_taxonomy_items')->where('id', $categoryId)->where('type', 'category')->value('code');

        return in_array($code, ['tops', 'outerwear'], true);
    }

    public function publishedVersionId(): ?int
    {
        $version = $this->publishedVersion();

        return $version === null ? null : (int) $version->id;
    }

    public function publishedVersion(): ?object
    {
        return DB::table('garment_taxonomy_versions')->where('status', 'published')->first();
    }

    public function version(int $versionId): ?object
    {
        return DB::table('garment_taxonomy_versions')->where('id', $versionId)->first();
    }

    /**
     * 前台展示只返回当前发布版本的有效选项。
     *
     * @return array<string, mixed>|null
     */
    public function present(?int $versionId = null): ?array
    {
        $version = $versionId === null
            ? $this->publishedVersion()
            : $this->version($versionId);

        if ($version === null) {
            return null;
        }

        return $this->format($version, $this->versionRows((int) $version->id, true), false);
    }

    /**
     * 后台读取稳定选项，包含停用项，供分类和标签分别管理使用。
     *
     * @return array<string, mixed>
     */
    public function presentAdmin(): array
    {
        $version = $this->publishedVersion();
        $rows = GarmentTaxonomyItem::query()
            ->orderBy('type')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (GarmentTaxonomyItem $item): object => (object) [
                'id' => $item->id,
                'type' => $item->type,
                'code' => $item->code,
                'label' => $item->label,
                'parent_id' => $item->parent_id,
                'status' => $item->status,
                'sort_order' => $item->sort_order,
                'created_at' => $item->created_at,
                'updated_at' => $item->updated_at,
            ]);

        return $this->format($version, $rows, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCategories(): array
    {
        $admin = $this->presentAdmin();

        return [
            'categories' => $admin['categories'],
            'version' => $admin['version'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentTags(): array
    {
        $admin = $this->presentAdmin();

        return [
            'tags' => $admin['tags'],
            'colors' => $admin['colors'],
            'patterns' => $admin['patterns'],
            'seasons' => $admin['seasons'],
            'occasions' => $admin['occasions'],
            'version' => $admin['version'],
        ];
    }

    /**
     * 校验顾客偏好使用的选项 ID 均为有效且状态为启用。
     *
     * @param  array<string, mixed>  $attributes
     */
    public function acceptsPreferenceIds(array $attributes, ?int $versionId = null): bool
    {
        $index = $this->optionIndex($versionId);
        $fields = [
            'occasion_ids' => 'occasion',
            'preferred_color_ids' => 'color',
            'avoided_color_ids' => 'color',
            'season_ids' => 'season',
        ];

        foreach ($fields as $field => $type) {
            if (! array_key_exists($field, $attributes)) {
                continue;
            }

            $ids = $attributes[$field] ?? [];

            if (! is_array($ids) || array_diff(array_map('intval', $ids), $index[$type]['ids']) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function acceptsGarmentIds(array $attributes, ?int $versionId = null): bool
    {
        $index = $this->optionIndex($versionId);
        $categoryId = $this->nullableInt($attributes['category_id'] ?? null);

        if ($categoryId === null || ! in_array($categoryId, $index['category']['ids'], true)) {
            return false;
        }

        $subcategoryId = $this->nullableInt($attributes['subcategory_id'] ?? null);

        if ($subcategoryId !== null) {
            if (! in_array($subcategoryId, $index['subcategory']['ids'], true)) {
                return false;
            }

            if (($index['subcategory']['parents'][$subcategoryId] ?? null) !== $categoryId) {
                return false;
            }
        }

        foreach (['color_id' => 'color', 'secondary_color_id' => 'color', 'pattern_id' => 'pattern'] as $field => $type) {
            $id = $this->nullableInt($attributes[$field] ?? null);

            if ($id !== null && ! in_array($id, $index[$type]['ids'], true)) {
                return false;
            }
        }

        foreach (['season_ids' => 'season', 'occasion_ids' => 'occasion'] as $field => $type) {
            $ids = $attributes[$field] ?? [];

            if (! is_array($ids) || array_diff(array_map('intval', $ids), $index[$type]['ids']) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function acceptsGarmentAttributes(array $attributes, ?int $versionId = null): bool
    {
        return $this->acceptsGarmentIds($attributes, $versionId);
    }

    /**
     * 读取版本快照中用于提示词的 code => 中文 label 映射。
     *
     * @return array<string, array<string, string>>
     */
    public function promptLabels(?int $versionId = null): array
    {
        $rows = $this->optionRows($versionId, true);
        $labels = [];

        foreach (self::TYPES as $type) {
            $labels[$type] = $rows->where('type', $type)
                ->mapWithKeys(fn (object $item): array => [(string) $item->code => (string) $item->label])
                ->all();
        }

        return $labels;
    }

    /**
     * @return array{category: array{ids: list<int>, codes: list<string>, labels: list<string>}, subcategory: array{ids: list<int>, codes: array<string, list<string>>, labels: list<string>, parents: array<int, int>}, color: array{ids: list<int>, codes: list<string>, labels: list<string>}, pattern: array{ids: list<int>, codes: list<string>, labels: list<string>}, season: array{ids: list<int>, codes: list<string>, labels: list<string>}, occasion: array{ids: list<int>, codes: list<string>, labels: list<string>}}
     */
    public function optionIndex(?int $versionId = null): array
    {
        $rows = $this->optionRows($versionId, true);
        $index = [];

        foreach (self::TYPES as $type) {
            $typed = $rows->where('type', $type)->values();
            $index[$type] = [
                'ids' => $typed->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                'codes' => $typed->pluck('code')->values()->all(),
                'labels' => $typed->pluck('label')->values()->all(),
            ];
        }

        $categoryCodes = $rows->where('type', 'category')->pluck('code', 'id')->all();
        $subcategoryCodes = [];
        $subcategoryParents = [];

        foreach ($rows->where('type', 'subcategory') as $item) {
            $parentCode = $categoryCodes[$item->parent_id] ?? null;

            if ($parentCode !== null) {
                $subcategoryCodes[$parentCode][] = $item->code;
            }

            if ($item->parent_id !== null) {
                $subcategoryParents[(int) $item->id] = (int) $item->parent_id;
            }
        }

        $index['subcategory']['codes'] = $subcategoryCodes;
        $index['subcategory']['parents'] = $subcategoryParents;

        return $index;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function optionDetails(?int $versionId = null): array
    {
        $rows = $this->optionRows($versionId, true);
        $details = [];

        foreach (self::TYPES as $type) {
            $details[$type] = [];

            foreach ($rows->where('type', $type) as $item) {
                $details[$type][(string) $item->code] = [
                    'id' => (int) $item->id,
                    'code' => (string) $item->code,
                    'label' => (string) $item->label,
                    'parent_id' => $item->parent_id === null ? null : (int) $item->parent_id,
                ];
            }
        }

        return $details;
    }

    /**
     * 将穿搭条件中的选项 ID 映射为指定版本里的选项 code。
     *
     * @param  array<string, mixed>  $conditions
     * @return array{occasion: string|null, seasons: list<string|null>, preferred_colors: list<string|null>, excluded_colors: list<string|null>}
     */
    public function conditionCodes(array $conditions, ?int $versionId = null): array
    {
        $options = $this->optionDetails($versionId);
        $codes = [];

        foreach ($options as $type => $items) {
            foreach ($items as $item) {
                $codes[$type][(int) $item['id']] = (string) $item['code'];
            }
        }

        $mapCodes = function (string $type, mixed $ids) use ($codes): array {
            if (! is_array($ids)) {
                return [];
            }

            return array_values(array_map(fn (mixed $id): ?string => is_numeric($id) ? ($codes[$type][(int) $id] ?? null) : null, $ids));
        };

        $occasionId = $conditions['occasion_id'] ?? null;

        return [
            'occasion' => is_numeric($occasionId) ? ($codes['occasion'][(int) $occasionId] ?? null) : null,
            'seasons' => $mapCodes('season', $conditions['season_ids'] ?? []),
            'preferred_colors' => $mapCodes('color', $conditions['preferred_color_ids'] ?? []),
            'excluded_colors' => $mapCodes('color', $conditions['excluded_color_ids'] ?? []),
        ];
    }

    /**
     * 保留穿搭条件原有字段，并在对应 ID 存在时补充创建时的选项 code。
     *
     * @param  array<string, mixed>  $conditions
     * @return array<string, mixed>
     */
    public function withConditionCodes(array $conditions, ?int $versionId = null): array
    {
        $codes = $this->conditionCodes($conditions, $versionId);

        foreach ([
            'occasion_id' => 'occasion',
            'season_ids' => 'seasons',
            'preferred_color_ids' => 'preferred_colors',
            'excluded_color_ids' => 'excluded_colors',
        ] as $idKey => $codeKey) {
            if (array_key_exists($idKey, $conditions)) {
                $conditions[$codeKey] = $codes[$codeKey];
            }
        }

        return $conditions;
    }

    /**
     * 读取当前启用选项或发布版本时的选项行。
     *
     * @return Collection<int, object>
     */
    public function optionRows(?int $versionId = null, bool $activeOnly = true): Collection
    {
        if ($versionId !== null) {
            return $this->versionRows($versionId, $activeOnly);
        }

        return GarmentTaxonomyItem::query()
            ->when($activeOnly, fn ($query) => $query->where('status', 'active'))
            ->orderBy('type')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (GarmentTaxonomyItem $item): object => (object) [
                'id' => (int) $item->id,
                'type' => (string) $item->type,
                'code' => (string) $item->code,
                'label' => (string) $item->label,
                'parent_id' => $item->parent_id === null ? null : (int) $item->parent_id,
                'status' => (string) $item->status,
                'sort_order' => (int) $item->sort_order,
            ])
            ->values();
    }

    /**
     * @param  array{code: string, label: string, sort_order?: int}  $attributes
     */
    public function createOption(string $type, array $attributes, int $managerId, string $ipAddress, ?int $parentId = null): GarmentTaxonomyItem
    {
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['type' => '未知的选项类型。']);
        }

        if ($type === 'subcategory') {
            if ($parentId === null || ! GarmentTaxonomyItem::query()->where('type', 'category')->where('status', 'active')->whereKey($parentId)->exists()) {
                throw ValidationException::withMessages(['parent_id' => '二级分类必须关联有效的一级分类。']);
            }
        } elseif ($parentId !== null) {
            throw ValidationException::withMessages(['parent_id' => '只有二级分类可以设置父级分类。']);
        }

        if (GarmentTaxonomyItem::query()->where('type', $type)->where('code', $attributes['code'])->exists()) {
            throw ValidationException::withMessages(['code' => '同类选项编码不能重复。']);
        }

        return DB::transaction(function () use ($type, $attributes, $managerId, $ipAddress, $parentId): GarmentTaxonomyItem {
            $sortOrder = $attributes['sort_order'] ?? (
                (int) GarmentTaxonomyItem::query()
                    ->where('type', $type)
                    ->when($parentId !== null, fn ($query) => $query->where('parent_id', $parentId))
                    ->max('sort_order') + 1
            );
            $item = GarmentTaxonomyItem::query()->create([
                'type' => $type,
                'code' => $attributes['code'],
                'label' => $attributes['label'],
                'parent_id' => $parentId,
                'status' => $attributes['status'] ?? 'active',
                'sort_order' => $sortOrder,
            ]);
            $this->audit($managerId, $ipAddress, 'garment_taxonomy.option.create', $item, null, $item->only(['id', 'type', 'code', 'label', 'parent_id', 'status', 'sort_order']));
            $this->publishSnapshot($managerId, $ipAddress, 'garment_taxonomy.option.create');

            return $item;
        }, attempts: 3);
    }

    /**
     * @param  array{label?: string, status?: string}  $attributes
     */
    public function updateOption(GarmentTaxonomyItem $item, array $attributes, int $managerId, string $ipAddress): GarmentTaxonomyItem
    {
        return DB::transaction(function () use ($item, $attributes, $managerId, $ipAddress): GarmentTaxonomyItem {
            $before = $item->only(['id', 'type', 'code', 'label', 'parent_id', 'status', 'sort_order']);
            $changes = array_intersect_key($attributes, array_flip(['label', 'status', 'sort_order']));

            if (array_key_exists('parent_id', $attributes) && $item->type === 'subcategory') {
                $parentId = $attributes['parent_id'] === null ? null : (int) $attributes['parent_id'];

                if ($parentId === null || ! GarmentTaxonomyItem::query()->where('type', 'category')->where('status', 'active')->whereKey($parentId)->exists()) {
                    throw ValidationException::withMessages(['parent_id' => '二级分类必须关联有效的一级分类。']);
                }

                if ($parentId !== $item->parent_id && $this->references($item->id) !== []) {
                    throw ValidationException::withMessages(['parent_id' => '已被业务记录引用的二级分类不能调整所属一级分类。']);
                }

                $changes['parent_id'] = $parentId;
            }

            $item->fill($changes)->save();
            $this->audit($managerId, $ipAddress, 'garment_taxonomy.option.update', $item, $before, $item->only(['id', 'type', 'code', 'label', 'parent_id', 'status', 'sort_order']));
            $this->publishSnapshot($managerId, $ipAddress, 'garment_taxonomy.option.update');

            return $item;
        }, attempts: 3);
    }

    /**
     * @param  list<int>  $ids
     */
    public function reorderOptions(string $type, ?int $parentId, array $ids, int $managerId, string $ipAddress): void
    {
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['type' => '未知的选项类型。']);
        }

        if ($type === 'subcategory' && $parentId === null) {
            throw ValidationException::withMessages(['parent_id' => '二级分类排序必须指定一级分类。']);
        }

        if ($type !== 'subcategory' && $parentId !== null) {
            throw ValidationException::withMessages(['parent_id' => '只有二级分类排序可以指定一级分类。']);
        }

        $ids = array_values(array_map('intval', $ids));
        $siblings = GarmentTaxonomyItem::query()
            ->where('type', $type)
            ->when($type === 'subcategory', fn ($query) => $query->where('parent_id', $parentId))
            ->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if (array_diff($siblings, $ids) !== [] || array_diff($ids, $siblings) !== []) {
            throw ValidationException::withMessages(['ids' => '排序必须包含该分组的全部选项。']);
        }

        DB::transaction(function () use ($type, $ids, $managerId, $ipAddress): void {
            $before = GarmentTaxonomyItem::query()
                ->whereIn('id', $ids)->orderBy('id')->pluck('sort_order', 'id')->all();

            foreach ($ids as $order => $id) {
                GarmentTaxonomyItem::query()->whereKey($id)->update(['sort_order' => $order]);
            }

            $after = GarmentTaxonomyItem::query()
                ->whereIn('id', $ids)->orderBy('id')->pluck('sort_order', 'id')->all();
            $this->auditRaw(
                $managerId,
                $ipAddress,
                'garment_taxonomy.option.reorder',
                'garment_taxonomy_type',
                $type,
                ['ids' => $before],
                ['ids' => $after],
            );
            $this->publishSnapshot($managerId, $ipAddress, 'garment_taxonomy.option.reorder');
        }, attempts: 3);
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function deleteOption(GarmentTaxonomyItem $item, int $managerId, string $ipAddress): array
    {
        $references = $this->references($item->id);

        if ($references !== []) {
            return [409, ['message' => '已被业务记录引用的选项不能删除。', 'option' => $this->presentItem($item), 'references' => $references]];
        }

        DB::transaction(function () use ($item, $managerId, $ipAddress): void {
            $before = $item->only(['id', 'type', 'code', 'label', 'parent_id', 'status', 'sort_order']);
            $item->delete();
            $this->auditRaw($managerId, $ipAddress, 'garment_taxonomy.option.delete', 'garment_taxonomy_item', (string) $before['id'], $before, null);
            $this->publishSnapshot($managerId, $ipAddress, 'garment_taxonomy.option.delete');
        }, attempts: 3);

        return [200, ['option' => $this->presentItem($item)]];
    }

    /**
     * @return list<array{resource: string, count: int, sample_ids: list<int>}>
     */
    public function references(int $itemId): array
    {
        $item = GarmentTaxonomyItem::query()->find($itemId);

        if ($item === null) {
            return [];
        }

        $references = [];
        $counts = [
            'garments' => $this->garmentReferenceCount($item),
            'outfit_snapshots' => $this->outfitSnapshotReferenceCount($item),
            'ai_tasks' => $this->aiTaskReferenceCount($item),
            'customer_preferences' => $this->preferenceReferenceCount($item),
        ];

        foreach ($counts as $resource => $count) {
            if ($count > 0) {
                $references[] = [
                    'resource' => $resource,
                    'count' => $count,
                    'sample_ids' => $this->referenceSampleIds($resource, $item),
                ];
            }
        }

        if ($item->type === 'category' && $item->children()->exists()) {
            $references[] = [
                'resource' => 'subcategories',
                'count' => $item->children()->count(),
                'sample_ids' => $item->children()->orderBy('id')->limit(5)->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            ];
        }

        return $references;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentItem(GarmentTaxonomyItem $item): array
    {
        return [
            'id' => $item->id,
            'type' => $item->type,
            'code' => $item->code,
            'label' => $item->label,
            'parent_id' => $item->parent_id,
            'status' => $item->status,
            'sort_order' => $item->sort_order,
        ];
    }

    public function publishSnapshot(int $managerId, string $ipAddress, string $action = 'garment_taxonomy.publish'): int
    {
        return DB::transaction(function () use ($managerId, $ipAddress, $action): int {
            $current = DB::table('garment_taxonomy_versions')
                ->where('status', 'published')
                ->lockForUpdate()
                ->first();
            $now = now();
            $versionId = DB::table('garment_taxonomy_versions')->insertGetId([
                'version' => (int) DB::table('garment_taxonomy_versions')->max('version') + 1,
                'status' => 'draft',
                'created_by_manager_id' => $managerId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $versionItemIds = [];
            $stableItems = GarmentTaxonomyItem::query()->orderBy('type')->orderBy('sort_order')->orderBy('id')->get();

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

            if ($current !== null) {
                DB::table('garment_taxonomy_versions')->where('id', $current->id)->update([
                    'status' => 'archived',
                    'updated_at' => $now,
                ]);
            }

            DB::table('garment_taxonomy_versions')->where('id', $versionId)->update([
                'status' => 'published',
                'published_by_manager_id' => $managerId,
                'published_at' => $now,
                'updated_at' => $now,
            ]);

            $this->auditRaw(
                $managerId,
                $ipAddress,
                $action,
                'garment_taxonomy_version',
                (string) $versionId,
                ['version_id' => $current?->id],
                ['version_id' => $versionId],
            );

            return $versionId;
        }, attempts: 3);
    }

    /**
     * @return Collection<int, object>
     */
    private function versionRows(int $versionId, bool $activeOnly): Collection
    {
        $rows = DB::table('garment_taxonomy_version_items')
            ->where('taxonomy_version_id', $versionId)
            ->when($activeOnly, fn ($query) => $query->where('status', 'active'))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $versionItemIds = $rows->pluck('taxonomy_item_id', 'id')->all();

        return $rows->map(fn (object $row): object => (object) [
            'id' => $row->taxonomy_item_id === null ? null : (int) $row->taxonomy_item_id,
            'type' => $row->type,
            'code' => $row->code,
            'label' => $row->label,
            'parent_id' => $row->parent_id === null ? null : ($versionItemIds[$row->parent_id] ?? null),
            'status' => $row->status,
            'sort_order' => (int) $row->sort_order,
        ])->filter(fn (object $row): bool => $row->id !== null)->values();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array<string, mixed>
     */
    private function format(?object $version, Collection $rows, bool $includeInactive): array
    {
        $rows = $includeInactive ? $rows : $rows->where('status', 'active');
        $categories = $rows->where('type', 'category')->map(fn (object $category): array => [
            'id' => $category->id,
            'code' => $category->code,
            'label' => $category->label,
            'sort_order' => $category->sort_order,
            'status' => $category->status,
            'parent_id' => $category->parent_id,
            'subcategories' => $rows->where('type', 'subcategory')
                ->where('parent_id', $category->id)
                ->map(fn (object $subcategory): array => [
                    'id' => $subcategory->id,
                    'code' => $subcategory->code,
                    'label' => $subcategory->label,
                    'sort_order' => $subcategory->sort_order,
                    'status' => $subcategory->status,
                    'parent_id' => $subcategory->parent_id,
                ])->values()->all(),
        ])->values()->all();
        $result = [
            'version' => $version === null ? null : [
                'id' => $version->id,
                'number' => $version->version,
                'published_at' => $version->published_at,
            ],
            'categories' => $categories,
        ];

        foreach (self::TAG_TYPES as $type) {
            $result[$type.'s'] = $rows->where('type', $type)->map(fn (object $item): array => [
                'id' => $item->id,
                'code' => $item->code,
                'label' => $item->label,
                'sort_order' => $item->sort_order,
                'status' => $item->status,
                'parent_id' => $item->parent_id,
            ])->values()->all();
        }

        $result['tags'] = [];

        foreach (self::TAG_TYPES as $type) {
            $result['tags'][$type] = $result[$type.'s'];
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    private function referenceSampleIds(string $resource, GarmentTaxonomyItem $item): array
    {
        $ids = match ($resource) {
            'garments' => Garment::query()
                ->when(in_array($item->type, ['category', 'subcategory', 'pattern'], true), fn ($query) => $query->where($item->type.'_id', $item->id))
                ->when($item->type === 'color', fn ($query) => $query->where(fn ($query) => $query->where('color_id', $item->id)->orWhere('secondary_color_id', $item->id)))
                ->when($item->type === 'season', fn ($query) => $query->whereHas('seasonItems', fn ($query) => $query->whereKey($item->id)))
                ->when($item->type === 'occasion', fn ($query) => $query->whereHas('occasionItems', fn ($query) => $query->whereKey($item->id)))
                ->limit(5)->pluck('id')->all(),
            'customer_preferences' => match ($item->type) {
                'color' => DB::table('customer_preference_preferred_colors')->where('taxonomy_item_id', $item->id)->limit(5)->pluck('customer_id')->all(),
                'season' => DB::table('customer_preference_seasons')->where('taxonomy_item_id', $item->id)->limit(5)->pluck('customer_id')->all(),
                'occasion' => DB::table('customer_preference_occasions')->where('taxonomy_item_id', $item->id)->limit(5)->pluck('customer_id')->all(),
                default => [],
            },
            default => [],
        };

        return array_values(array_map('intval', $ids));
    }

    private function garmentReferenceCount(GarmentTaxonomyItem $item): int
    {
        $query = Garment::query();
        $table = match ($item->type) {
            'category' => 'category_id',
            'subcategory' => 'subcategory_id',
            'color' => 'color_id',
            'pattern' => 'pattern_id',
            'season' => 'season',
            'occasion' => 'occasion',
            default => null,
        };

        if ($table === null) {
            return 0;
        }

        if ($item->type === 'color') {
            $query->where(fn ($query) => $query->where('color_id', $item->id)->orWhere('secondary_color_id', $item->id));
        } elseif ($item->type === 'season' || $item->type === 'occasion') {
            $tableName = $item->type === 'season' ? 'garment_season' : 'garment_occasion';
            $count = DB::table($tableName)->where('taxonomy_item_id', $item->id)->count();

            return (int) $count;
        } else {
            $query->where($table, $item->id);
        }

        return $query->count();
    }

    private function outfitSnapshotReferenceCount(GarmentTaxonomyItem $item): int
    {
        $query = DB::table('outfit_items')
            ->join('outfits', 'outfits.id', '=', 'outfit_items.outfit_id')
            ->whereNull('outfits.deleted_at');
        $field = match ($item->type) {
            'category', 'subcategory', 'color', 'pattern' => $item->type,
            'season' => 'seasons',
            'occasion' => 'occasions',
            default => null,
        };

        if ($field === null) {
            return 0;
        }

        if ($item->type === 'color') {
            $query->where(function ($query) use ($item, $field): void {
                $query->where('outfit_items.item_snapshot->'.$field.'_id', $item->id)
                    ->orWhere('outfit_items.item_snapshot->secondary_color_id', $item->id)
                    ->orWhere('outfit_items.item_snapshot->'.$field, $item->code)
                    ->orWhere('outfit_items.item_snapshot->secondary_color', $item->code);
            });
        } elseif ($item->type === 'season' || $item->type === 'occasion') {
            $query->where(function ($query) use ($item, $field): void {
                $query->whereJsonContains('outfit_items.item_snapshot->'.$field.'_ids', $item->id)
                    ->orWhereJsonContains('outfit_items.item_snapshot->'.$field, $item->code);
            });
        } else {
            $query->where(function ($query) use ($item, $field): void {
                $query->where('outfit_items.item_snapshot->'.$field.'_id', $item->id)
                    ->orWhere('outfit_items.item_snapshot->'.$field, $item->code);
            });
        }

        return (int) $query->count();
    }

    private function aiTaskReferenceCount(GarmentTaxonomyItem $item): int
    {
        $query = AiTask::query();
        $fields = [];

        if (in_array($item->type, ['category', 'subcategory', 'color', 'pattern'], true)) {
            $fields[] = 'result->attributes->'.$item->type;
            $fields[] = 'result->attributes->'.$item->type.'_id';
        }

        if ($item->type === 'color') {
            $fields[] = 'result->attributes->secondary_color';
            $fields[] = 'result->attributes->secondary_color_id';
            $fields[] = 'input->preferred_colors';
            $fields[] = 'input->excluded_colors';
            $fields[] = 'input->preferred_color_ids';
            $fields[] = 'input->excluded_color_ids';
        }

        if ($item->type === 'season') {
            $fields[] = 'result->attributes->seasons';
            $fields[] = 'result->attributes->season_ids';
            $fields[] = 'input->seasons';
            $fields[] = 'input->season_ids';
        }

        if ($item->type === 'occasion') {
            $fields[] = 'result->attributes->occasions';
            $fields[] = 'result->attributes->occasion_ids';
            $fields[] = 'input->occasion';
            $fields[] = 'input->occasions';
            $fields[] = 'input->occasion_id';
            $fields[] = 'input->occasion_ids';
        }

        $query->where(function ($query) use ($fields, $item): void {
            foreach ($fields as $field) {
                if (str_ends_with($field, '_ids') || in_array($field, ['input->preferred_colors', 'input->excluded_colors', 'result->attributes->seasons', 'result->attributes->occasions', 'input->seasons', 'input->occasions'], true)) {
                    $query->orWhereJsonContains($field, str_ends_with($field, '_ids') ? $item->id : $item->code);
                } else {
                    $query->orWhere($field, str_ends_with($field, '_id') ? $item->id : $item->code);
                }
            }
        });

        return $query->count();
    }

    private function preferenceReferenceCount(GarmentTaxonomyItem $item): int
    {
        $table = match ($item->type) {
            'color' => ['customer_preference_preferred_colors', 'customer_preference_avoided_colors'],
            'season' => ['customer_preference_seasons'],
            'occasion' => ['customer_preference_occasions'],
            default => [],
        };
        $count = 0;

        foreach ($table as $name) {
            $count += DB::table($name)->where('taxonomy_item_id', $item->id)->count();
        }

        return (int) $count;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function audit(int $managerId, string $ipAddress, string $action, GarmentTaxonomyItem $item, ?array $oldValues, ?array $newValues): void
    {
        $this->auditRaw($managerId, $ipAddress, $action, 'garment_taxonomy_item', (string) $item->id, $oldValues, $newValues);
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function auditRaw(int $managerId, string $ipAddress, string $action, string $subjectType, string $subjectId, ?array $oldValues, ?array $newValues): void
    {
        DB::table('admin_audit_logs')->insert([
            'manager_id' => $managerId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'old_values' => $oldValues === null ? null : json_encode($oldValues, JSON_THROW_ON_ERROR),
            'new_values' => $newValues === null ? null : json_encode($newValues, JSON_THROW_ON_ERROR),
            'ip_address' => $ipAddress,
            'created_at' => now(),
        ]);
    }
}
