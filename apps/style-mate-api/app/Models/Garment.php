<?php

namespace App\Models;

use Database\Factories\GarmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id 衣物唯一标识
 * @property int|null $store_id 所属门店 ID；个人衣物为空
 * @property int|null $customer_id 所属消费者账号 ID；门店衣物为空
 * @property int|null $created_by_employee_id 创建衣物的员工账号 ID
 * @property string|null $image_ref 私有存储中的图片引用
 * @property string $category 衣物类别
 * @property string|null $subcategory 衣物子类别
 * @property string|null $color 主要颜色
 * @property string|null $secondary_color 辅助颜色
 * @property string|null $pattern 衣物图案
 * @property string|null $gender 适用性别：male、female 或 unisex
 * @property string|null $top_role 上身穿着角色
 * @property array<array-key, mixed> $seasons 适用季节列表
 * @property array<array-key, mixed> $occasions 适用场景列表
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
 *
 * @method static \Database\Factories\GarmentFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereBrand($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereCategory($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereColor($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereCreatedByEmployeeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereImageRef($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereOccasions($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment wherePattern($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment wherePrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereRecognitionTaskId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereSaleStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereSeasons($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereSecondaryColor($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereSize($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereSource($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereStoreId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereSubcategory($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereTaxonomyVersionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment whereUpdatedAt($value)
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
    'recognition_task_id',
    'category',
    'subcategory',
    'color',
    'secondary_color',
    'pattern',
    'gender',
    'top_role',
    'seasons',
    'occasions',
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

    /**
     * Get the store owning this garment, when it is a store item.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the customer owning this garment, when it is personal.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the employee who entered a store garment.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get outfit-item snapshots that reference this garment.
     *
     * @return HasMany<OutfitItem, $this>
     */
    public function outfitItems(): HasMany
    {
        return $this->hasMany(OutfitItem::class);
    }

    /**
     * Cast JSON labels, price, and deletion time.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seasons' => 'array',
            'occasions' => 'array',
            'price' => 'decimal:2',
            'deleted_at' => 'datetime',
        ];
    }
}
