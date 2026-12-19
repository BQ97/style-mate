<?php

namespace App\Models;

use Database\Factories\OutfitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id 搭配方案唯一标识
 * @property int|null $store_id 所属门店 ID；消费者方案为空
 * @property int|null $customer_id 方案所属消费者账号 ID；门店方案为空
 * @property int|null $created_by_employee_id 创建方案的员工账号 ID
 * @property int|null $created_by_customer_id 创建方案的消费者账号 ID
 * @property int|null $service_id 关联的门店服务记录 ID；草稿或个人方案为空
 * @property string $status 搭配方案状态
 * @property string|null $title 搭配方案标题
 * @property array<array-key, mixed> $conditions 生成搭配时使用的条件
 * @property string|null $plan_gender 方案类型：male 或 female
 * @property string|null $description 搭配说明
 * @property string|null $summary 方案列表摘要
 * @property string|null $origin 方案来源：custom、ai_wardrobe 或 ai_selected；历史方案为空
 * @property int|null $claim_id 关联的消费者领取记录 ID；未领取时为空
 * @property Carbon|null $deleted_at 软删除时间
 * @property Carbon|null $created_at 方案创建时间
 * @property Carbon|null $updated_at 方案最后更新时间
 * @property string|null $mannequin_image_ref
 * @property int|null $taxonomy_version_id
 * @property Carbon|null $favorited_at 顾客收藏时间；未收藏时为空
 * @property-read ServiceClaim|null $claim
 * @property-read Customer|null $createdByCustomer
 * @property-read Employee|null $createdByEmployee
 * @property-read Customer|null $customer
 * @property-read Collection<int, OutfitItem> $items
 * @property-read int|null $items_count
 * @property-read ServiceRecord|null $service
 * @property-read Store|null $store
 *
 * @method static \Database\Factories\OutfitFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereClaimId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereConditions($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereCreatedByCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereCreatedByEmployeeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereFavoritedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereMannequinImageRef($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereServiceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereStoreId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereTaxonomyVersionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Outfit withoutTrashed()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'store_id',
    'customer_id',
    'created_by_employee_id',
    'created_by_customer_id',
    'taxonomy_version_id',
    'service_id',
    'status',
    'favorited_at',
    'title',
    'conditions',
    'plan_gender',
    'description',
    'summary',
    'origin',
    'mannequin_image_ref',
    'claim_id',
])]
class Outfit extends Model
{
    /** @use HasFactory<OutfitFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the store that owns this outfit, if it is an employee-created plan.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the customer who owns this personal copy, if any.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the employee who created this store outfit.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get the customer who created this personal outfit.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function createdByCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'created_by_customer_id');
    }

    /**
     * Get the store service associated with this outfit.
     *
     * @return BelongsTo<ServiceRecord, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(ServiceRecord::class, 'service_id');
    }

    /**
     * Get the claim that produced this personal copy.
     *
     * @return BelongsTo<ServiceClaim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(ServiceClaim::class, 'claim_id');
    }

    /**
     * Get the ordered garment snapshots in this outfit.
     *
     * @return HasMany<OutfitItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OutfitItem::class)->orderBy('position');
    }

    /**
     * Cast conditions and deletion time.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'favorited_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
