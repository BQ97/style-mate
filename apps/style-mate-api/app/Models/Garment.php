<?php

namespace App\Models;

use App\Support\TaxonomyReference;
use Database\Factories\GarmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id 衣物唯一标识
 * @property int|null $store_id 所属门店 ID；个人衣物为空
 * @property int|null $customer_id 所属消费者账号 ID；门店衣物为空
 * @property int|null $created_by_employee_id 创建衣物的员工账号 ID
 * @property string|null $image_ref 私有存储中的图片引用
 * @property string|null $title 衣物标题；历史衣物可为空
 * @property int|null $category_id 衣物类别选项 ID
 * @property int|null $subcategory_id 衣物子类别选项 ID
 * @property int|null $color_id 主要颜色选项 ID
 * @property int|null $secondary_color_id 辅助颜色选项 ID
 * @property int|null $pattern_id 衣物图案选项 ID
 * @property string|null $category 衣物类别编码（兼容旧接口）
 * @property string|null $subcategory 衣物子类别编码（兼容旧接口）
 * @property string|null $color 主要颜色编码（兼容旧接口）
 * @property string|null $secondary_color 辅助颜色编码（兼容旧接口）
 * @property string|null $pattern 衣物图案编码（兼容旧接口）
 * @property string|null $gender 适用性别：male、female 或 unisex
 * @property string|null $top_role 上身穿着角色
 * @property list<string> $seasons 适用季节编码列表（兼容旧接口）
 * @property list<string> $occasions 适用场景编码列表（兼容旧接口）
 * @property list<int> $season_ids 适用季节选项 ID 列表
 * @property list<int> $occasion_ids 适用场景选项 ID 列表
 * @property list<string> $season_labels 适用季节名称列表
 * @property list<string> $occasion_labels 适用场景名称列表
 * @property string|null $category_label 类别名称
 * @property string|null $subcategory_label 子类别名称
 * @property string|null $color_label 主要颜色名称
 * @property string|null $secondary_color_label 辅助颜色名称
 * @property string|null $pattern_label 图案名称
 * @property string $source 衣物录入来源
 * @property string|null $size 衣物尺码
 * @property string|null $brand 衣物品牌
 * @property numeric|null $price 商品价格；非商品衣物可为空
 * @property string|null $sale_status 商品可售状态
 * @property string|null $notes 衣物备注
 * @property Carbon|null $deleted_at 软删除时间
 * @property Carbon|null $created_at 记录创建时间
 * @property Carbon|null $updated_at 记录最后更新时间
 * @property int|null $recognition_task_id
 * @property int|null $taxonomy_version_id
 * @property-read Employee|null $createdByEmployee
 * @property-read Customer|null $customer
 * @property-read Collection<int, OutfitItem> $outfitItems
 * @property-read int|null $outfit_items_count
 * @property-read Store|null $store
 * @property-read GarmentTaxonomyItem|null $categoryItem
 * @property-read GarmentTaxonomyItem|null $subcategoryItem
 * @property-read GarmentTaxonomyItem|null $colorItem
 * @property-read GarmentTaxonomyItem|null $secondaryColorItem
 * @property-read GarmentTaxonomyItem|null $patternItem
 * @property-read Collection<int, GarmentTaxonomyItem> $seasonItems
 * @property-read Collection<int, GarmentTaxonomyItem> $occasionItems
 *
 * @method static \Database\Factories\GarmentFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment withoutTrashed()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'store_id',
    'customer_id',
    'created_by_employee_id',
    'taxonomy_version_id',
    'image_ref',
    'title',
    'recognition_task_id',
    'category',
    'subcategory',
    'color',
    'secondary_color',
    'pattern',
    'category_id',
    'subcategory_id',
    'color_id',
    'secondary_color_id',
    'pattern_id',
    'gender',
    'top_role',
    'seasons',
    'occasions',
    'season_ids',
    'occasion_ids',
    'source',
    'size',
    'brand',
    'price',
    'sale_status',
    'notes',
])]
class Garment extends Model
{
    /** @use HasFactory<GarmentFactory> */
    use HasFactory, SoftDeletes;

    /** @var list<int>|null */
    private ?array $pendingSeasonIds = null;

    /** @var list<int>|null */
    private ?array $pendingOccasionIds = null;

    protected static function booted(): void
    {
        static::saved(function (Garment $garment): void {
            if ($garment->pendingSeasonIds !== null) {
                $garment->seasonItems()->sync($garment->pendingSeasonIds);
                $garment->unsetRelation('seasonItems');
                $garment->pendingSeasonIds = null;
            }

            if ($garment->pendingOccasionIds !== null) {
                $garment->occasionItems()->sync($garment->pendingOccasionIds);
                $garment->unsetRelation('occasionItems');
                $garment->pendingOccasionIds = null;
            }
        });
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * @return HasMany<OutfitItem, $this>
     */
    public function outfitItems(): HasMany
    {
        return $this->hasMany(OutfitItem::class);
    }

    /**
     * @return BelongsTo<GarmentTaxonomyItem, $this>
     */
    public function categoryItem(): BelongsTo
    {
        return $this->belongsTo(GarmentTaxonomyItem::class, 'category_id');
    }

    /**
     * @return BelongsTo<GarmentTaxonomyItem, $this>
     */
    public function subcategoryItem(): BelongsTo
    {
        return $this->belongsTo(GarmentTaxonomyItem::class, 'subcategory_id');
    }

    /**
     * @return BelongsTo<GarmentTaxonomyItem, $this>
     */
    public function colorItem(): BelongsTo
    {
        return $this->belongsTo(GarmentTaxonomyItem::class, 'color_id');
    }

    /**
     * @return BelongsTo<GarmentTaxonomyItem, $this>
     */
    public function secondaryColorItem(): BelongsTo
    {
        return $this->belongsTo(GarmentTaxonomyItem::class, 'secondary_color_id');
    }

    /**
     * @return BelongsTo<GarmentTaxonomyItem, $this>
     */
    public function patternItem(): BelongsTo
    {
        return $this->belongsTo(GarmentTaxonomyItem::class, 'pattern_id');
    }

    /**
     * @return BelongsToMany<GarmentTaxonomyItem, $this>
     */
    public function seasonItems(): BelongsToMany
    {
        return $this->belongsToMany(GarmentTaxonomyItem::class, 'garment_season', 'garment_id', 'taxonomy_item_id');
    }

    /**
     * @return BelongsToMany<GarmentTaxonomyItem, $this>
     */
    public function occasionItems(): BelongsToMany
    {
        return $this->belongsToMany(GarmentTaxonomyItem::class, 'garment_occasion', 'garment_id', 'taxonomy_item_id');
    }

    public function getCategoryAttribute(): ?string
    {
        return $this->categoryItem?->code;
    }

    public function getSubcategoryAttribute(): ?string
    {
        return $this->subcategoryItem?->code;
    }

    public function getColorAttribute(): ?string
    {
        return $this->colorItem?->code;
    }

    public function getSecondaryColorAttribute(): ?string
    {
        return $this->secondaryColorItem?->code;
    }

    public function getPatternAttribute(): ?string
    {
        return $this->patternItem?->code;
    }

    public function getCategoryLabelAttribute(): ?string
    {
        return $this->categoryItem?->label;
    }

    public function getSubcategoryLabelAttribute(): ?string
    {
        return $this->subcategoryItem?->label;
    }

    public function getColorLabelAttribute(): ?string
    {
        return $this->colorItem?->label;
    }

    public function getSecondaryColorLabelAttribute(): ?string
    {
        return $this->secondaryColorItem?->label;
    }

    public function getPatternLabelAttribute(): ?string
    {
        return $this->patternItem?->label;
    }

    /**
     * @return list<string>
     */
    public function getSeasonsAttribute(): array
    {
        return $this->pendingSeasonIds !== null
            ? TaxonomyReference::codes('season', $this->pendingSeasonIds)
            : $this->seasonItems->pluck('code')->values()->all();
    }

    /**
     * @return list<string>
     */
    public function getOccasionsAttribute(): array
    {
        return $this->pendingOccasionIds !== null
            ? TaxonomyReference::codes('occasion', $this->pendingOccasionIds)
            : $this->occasionItems->pluck('code')->values()->all();
    }

    /**
     * @return list<int>
     */
    public function getSeasonIdsAttribute(): array
    {
        return $this->pendingSeasonIds ?? $this->seasonItems->pluck('id')->values()->all();
    }

    /**
     * @return list<int>
     */
    public function getOccasionIdsAttribute(): array
    {
        return $this->pendingOccasionIds ?? $this->occasionItems->pluck('id')->values()->all();
    }

    /**
     * @return list<string>
     */
    public function getSeasonLabelsAttribute(): array
    {
        return $this->pendingSeasonIds !== null
            ? TaxonomyReference::labels('season', $this->pendingSeasonIds)
            : $this->seasonItems->pluck('label')->values()->all();
    }

    /**
     * @return list<string>
     */
    public function getOccasionLabelsAttribute(): array
    {
        return $this->pendingOccasionIds !== null
            ? TaxonomyReference::labels('occasion', $this->pendingOccasionIds)
            : $this->occasionItems->pluck('label')->values()->all();
    }

    public function setCategoryAttribute(mixed $value): void
    {
        $this->attributes['category_id'] = $this->resolveId('category', $value);
    }

    public function setSubcategoryAttribute(mixed $value): void
    {
        $this->attributes['subcategory_id'] = $this->resolveId('subcategory', $value);
    }

    public function setColorAttribute(mixed $value): void
    {
        $this->attributes['color_id'] = $this->resolveId('color', $value);
    }

    public function setSecondaryColorAttribute(mixed $value): void
    {
        $this->attributes['secondary_color_id'] = $this->resolveId('color', $value);
    }

    public function setPatternAttribute(mixed $value): void
    {
        $this->attributes['pattern_id'] = $this->resolveId('pattern', $value);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setSeasonsAttribute(?array $value): void
    {
        $this->pendingSeasonIds = TaxonomyReference::ids('season', $value ?? []);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setOccasionsAttribute(?array $value): void
    {
        $this->pendingOccasionIds = TaxonomyReference::ids('occasion', $value ?? []);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setSeasonIdsAttribute(?array $value): void
    {
        $this->pendingSeasonIds = TaxonomyReference::ids('season', $value ?? []);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setOccasionIdsAttribute(?array $value): void
    {
        $this->pendingOccasionIds = TaxonomyReference::ids('occasion', $value ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    public function taxonomySnapshot(bool $withLabels = false): array
    {
        $this->loadMissing([
            'categoryItem', 'subcategoryItem', 'colorItem', 'secondaryColorItem', 'patternItem',
            'seasonItems', 'occasionItems',
        ]);

        $snapshot = [
            'category' => $this->categoryItem?->code,
            'category_id' => $this->category_id,
            'subcategory' => $this->subcategoryItem?->code,
            'subcategory_id' => $this->subcategory_id,
            'color' => $this->colorItem?->code,
            'color_id' => $this->color_id,
            'secondary_color' => $this->secondaryColorItem?->code,
            'secondary_color_id' => $this->secondary_color_id,
            'pattern' => $this->patternItem?->code,
            'pattern_id' => $this->pattern_id,
            'seasons' => $this->seasonItems->pluck('code')->values()->all(),
            'season_ids' => $this->seasonItems->pluck('id')->values()->all(),
            'occasions' => $this->occasionItems->pluck('code')->values()->all(),
            'occasion_ids' => $this->occasionItems->pluck('id')->values()->all(),
        ];

        if ($withLabels) {
            $snapshot = [
                ...$snapshot,
                'category_label' => $this->categoryItem?->label,
                'subcategory_label' => $this->subcategoryItem?->label,
                'color_label' => $this->colorItem?->label,
                'secondary_color_label' => $this->secondaryColorItem?->label,
                'pattern_label' => $this->patternItem?->label,
                'season_labels' => $this->seasonItems->pluck('label')->values()->all(),
                'occasion_labels' => $this->occasionItems->pluck('label')->values()->all(),
            ];
        }

        return $snapshot;
    }

    private function resolveId(string $type, mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || ctype_digit((string) $value)) {
            return TaxonomyReference::existingId($type, (int) $value);
        }

        return TaxonomyReference::idByCode($type, (string) $value);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'deleted_at' => 'datetime',
        ];
    }
}
