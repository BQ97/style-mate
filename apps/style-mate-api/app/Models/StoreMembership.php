<?php

namespace App\Models;

use Database\Factories\StoreMembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id 门店成员关系唯一标识
 * @property int $store_id 所属门店 ID
 * @property int $employee_id 员工账号 ID
 * @property string $name 申请或加入时填写的姓名
 * @property string $status 成员关系状态
 * @property int|null $reviewed_by_employee_id 审批员工账号 ID
 * @property Carbon|null $reviewed_at 审批时间
 * @property Carbon|null $created_at 关系记录创建时间
 * @property Carbon|null $updated_at 关系记录最后更新时间
 * @property-read Employee $employee
 * @property-read Employee|null $reviewedByEmployee
 * @property-read Store $store
 *
 * @method static \Database\Factories\StoreMembershipFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership whereEmployeeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership whereReviewedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership whereReviewedByEmployeeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership whereStoreId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['store_id', 'employee_id', 'name', 'status', 'reviewed_by_employee_id', 'reviewed_at'])]
class StoreMembership extends Model
{
    /** @use HasFactory<StoreMembershipFactory> */
    use HasFactory;

    /**
     * Get the store for this membership.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the employee holding this membership.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Get the employee who reviewed this membership request.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function reviewedByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewed_by_employee_id');
    }

    /**
     * Cast the membership review time.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }
}
