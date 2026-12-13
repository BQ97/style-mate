<?php

namespace App\Models;

use Database\Factories\ServiceRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id 门店服务记录唯一标识
 * @property int $store_id 服务所属门店 ID
 * @property int $created_by_employee_id 创建服务记录的员工账号 ID
 * @property string|null $customer_name 顾客姓名；匿名服务时为空
 * @property string|null $customer_phone 顾客手机号；未主动提供时为空
 * @property string|null $needs 顾客需求摘要
 * @property Carbon|null $created_at 服务记录创建时间
 * @property Carbon|null $updated_at 服务记录最后更新时间
 * @property-read ServiceClaim|null $claim
 * @property-read Collection<int, ServiceClaimLink> $claimLinks
 * @property-read int|null $claim_links_count
 * @property-read Employee $createdByEmployee
 * @property-read Collection<int, Outfit> $outfits
 * @property-read int|null $outfits_count
 * @property-read Store $store
 *
 * @method static \Database\Factories\ServiceRecordFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord whereCreatedByEmployeeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord whereCustomerName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord whereCustomerPhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord whereNeeds($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord whereStoreId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceRecord whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'store_id',
    'created_by_employee_id',
    'customer_name',
    'customer_phone',
    'needs',
])]
class ServiceRecord extends Model
{
    /** @use HasFactory<ServiceRecordFactory> */
    use HasFactory;

    /**
     * Get the store providing this service.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the employee who created this service record.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get claim links created for this service.
     *
     * @return HasMany<ServiceClaimLink, $this>
     */
    public function claimLinks(): HasMany
    {
        return $this->hasMany(ServiceClaimLink::class, 'service_id');
    }

    /**
     * Get the single claim allowed for this service.
     *
     * @return HasOne<ServiceClaim, $this>
     */
    public function claim(): HasOne
    {
        return $this->hasOne(ServiceClaim::class, 'service_id');
    }

    /**
     * Get outfit plans associated with this service.
     *
     * @return HasMany<Outfit, $this>
     */
    public function outfits(): HasMany
    {
        return $this->hasMany(Outfit::class, 'service_id');
    }
}
