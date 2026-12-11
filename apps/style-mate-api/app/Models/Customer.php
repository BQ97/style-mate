<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @property-read Collection<int, AiTask> $aiTasks
 * @property-read int|null $ai_tasks_count
 * @property-read Collection<int, Garment> $garments
 * @property-read int|null $garments_count
 * @property-read Collection<int, Outfit> $outfits
 * @property-read int|null $outfits_count
 * @property-read Collection<int, ServiceClaim> $serviceClaims
 * @property-read int|null $service_claims_count
 * @property-read Collection<int, PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 *
 * @method static \Database\Factories\CustomerFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'name',
    'nickname',
    'mobile',
    'last_login_at',
    'mini_appid',
    'mini_openid',
    'serv_appid',
    'serv_openid',
    'unionid',
    'status',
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
