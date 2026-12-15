<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @property int $id
 * @property string|null $name
 * @property string|null $nickname
 * @property string|null $gender 账号性别：male 或 female
 * @property string $mobile
 * @property Carbon|null $last_login_at
 * @property string|null $mini_appid
 * @property string|null $mini_openid
 * @property string|null $serv_appid
 * @property string|null $serv_openid
 * @property string|null $unionid
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, AiTask> $aiTasks
 * @property-read int|null $ai_tasks_count
 * @property-read Collection<int, Garment> $garments
 * @property-read int|null $garments_count
 * @property-read Collection<int, Outfit> $outfits
 * @property-read int|null $outfits_count
 * @property-read Collection<int, ServiceClaim> $serviceClaims
 * @property-read int|null $service_claims_count
 * @property-read CustomerStylePreference|null $stylePreference
 * @property-read Collection<int, PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 *
 * @method static \Database\Factories\CustomerFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereLastLoginAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereMiniAppid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereMiniOpenid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereMobile($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereNickname($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereServAppid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereServOpenid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereUnionid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'name',
    'nickname',
    'gender',
    'mobile',
    'last_login_at',
    'mini_appid',
    'mini_openid',
    'serv_appid',
    'serv_openid',
    'unionid',
    'status',
    'default_subject_id',
])]
#[Hidden(['mobile', 'mini_appid', 'mini_openid', 'serv_appid', 'serv_openid', 'unionid'])]
class Customer extends Authenticatable
{
    /** @use HasFactory<CustomerFactory> */
    use HasApiTokens, HasFactory;

    /**
     * Cast customer login timestamps.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * Get this customer's personal garments.
     *
     * @return HasMany<Garment, $this>
     */
    public function garments(): HasMany
    {
        return $this->hasMany(Garment::class);
    }

    /**
     * Get AI tasks initiated by this customer.
     *
     * @return HasMany<AiTask, $this>
     */
    public function aiTasks(): HasMany
    {
        return $this->hasMany(AiTask::class, 'created_by_customer_id');
    }

    /**
     * Get subject records owned by this customer.
     *
     * @return HasMany<Subject, $this>
     */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function defaultSubject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'default_subject_id');
    }

    /**
     * Get service claims owned by this customer.
     *
     * @return HasMany<ServiceClaim, $this>
     */
    public function serviceClaims(): HasMany
    {
        return $this->hasMany(ServiceClaim::class);
    }

    /**
     * Get outfit plans owned by this customer.
     *
     * @return HasMany<Outfit, $this>
     */
    public function outfits(): HasMany
    {
        return $this->hasMany(Outfit::class);
    }

    /**
     * Get this customer's optional styling preferences.
     *
     * @return HasOne<CustomerStylePreference, $this>
     */
    public function stylePreference(): HasOne
    {
        return $this->hasOne(CustomerStylePreference::class);
    }
}
