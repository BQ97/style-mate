<?php

namespace App\Models;

use Database\Factories\StoreInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id 门店邀请唯一标识
 * @property int $store_id 受邀加入的门店 ID
 * @property int $created_by_employee_id 创建邀请的员工账号 ID
 * @property string $token_hash 邀请令牌的 SHA-256 十六进制摘要
 * @property Carbon $expires_at 邀请失效时间
 * @property Carbon|null $revoked_at 邀请撤销时间
 * @property int|null $used_by_employee_id 接受邀请的员工账号 ID
 * @property Carbon|null $used_at 邀请使用时间
 * @property Carbon $created_at 邀请创建时间
 * @property-read Employee $createdByEmployee
 * @property-read Store $store
 * @property-read Employee|null $usedByEmployee
 *
 * @method static \Database\Factories\StoreInvitationFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation whereCreatedByEmployeeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation whereExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation whereRevokedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation whereStoreId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation whereTokenHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation whereUsedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation whereUsedByEmployeeId($value)
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'store_id',
    'created_by_employee_id',
    'token_hash',
    'expires_at',
    'revoked_at',
    'used_by_employee_id',
    'used_at',
    'created_at',
])]
#[Hidden(['token_hash'])]
class StoreInvitation extends Model
{
    public const UPDATED_AT = null;

    /** @use HasFactory<StoreInvitationFactory> */
    use HasFactory;

    /**
     * Get the store receiving this invitation.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the employee who created this invitation.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get the employee who accepted this invitation.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function usedByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'used_by_employee_id');
    }

    /**
     * Cast invitation lifecycle timestamps.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
