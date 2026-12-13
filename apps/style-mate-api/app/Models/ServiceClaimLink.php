<?php

namespace App\Models;

use Database\Factories\ServiceClaimLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id 服务领取入口唯一标识
 * @property int $service_id 关联的门店服务记录 ID
 * @property int $created_by_employee_id 创建领取入口的员工账号 ID
 * @property string $token_hash 领取令牌的 SHA-256 十六进制摘要
 * @property Carbon $expires_at 领取入口失效时间
 * @property Carbon|null $revoked_at 领取入口撤销时间
 * @property Carbon $created_at 领取入口创建时间
 * @property-read Collection<int, ServiceClaim> $claims
 * @property-read int|null $claims_count
 * @property-read Employee $createdByEmployee
 * @property-read ServiceRecord $service
 *
 * @method static \Database\Factories\ServiceClaimLinkFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink whereCreatedByEmployeeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink whereExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink whereRevokedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink whereServiceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ServiceClaimLink whereTokenHash($value)
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'service_id',
    'created_by_employee_id',
    'token_hash',
    'expires_at',
    'revoked_at',
    'created_at',
])]
#[Hidden(['token_hash'])]
class ServiceClaimLink extends Model
{
    public const UPDATED_AT = null;

    /** @use HasFactory<ServiceClaimLinkFactory> */
    use HasFactory;

    /**
     * Get the service record associated with this link.
     *
     * @return BelongsTo<ServiceRecord, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(ServiceRecord::class, 'service_id');
    }

    /**
     * Get the employee who created this link.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get the claims made through this link.
     *
     * @return HasMany<ServiceClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(ServiceClaim::class, 'claim_link_id');
    }

    /**
     * Cast invitation expiry and revocation timestamps.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
