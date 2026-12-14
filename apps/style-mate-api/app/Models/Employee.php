<?php

namespace App\Models;

use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @property int $id
 * @property string|null $name
 * @property string|null $nickname
 * @property string $mobile
 * @property Carbon|null $last_login_at
 * @property string|null $mini_appid
 * @property string|null $mini_openid
 * @property string|null $serv_appid
 * @property string|null $serv_openid
 * @property string|null $unionid
 * @property string $role
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, AiTask> $aiTasks
 * @property-read int|null $ai_tasks_count
 * @property-read Collection<int, Garment> $garmentsCreated
 * @property-read int|null $garments_created_count
 * @property-read Collection<int, StoreInvitation> $invitationsCreated
 * @property-read int|null $invitations_created_count
 * @property-read Collection<int, StoreMembership> $memberships
 * @property-read int|null $memberships_count
 * @property-read Collection<int, ServiceRecord> $serviceRecords
 * @property-read int|null $service_records_count
 * @property-read Collection<int, Store> $storesCreated
 * @property-read int|null $stores_created_count
 * @property-read Collection<int, PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 *
 * @method static \Database\Factories\EmployeeFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereLastLoginAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereMiniAppid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereMiniOpenid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereMobile($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereNickname($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereRole($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereServAppid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereServOpenid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereUnionid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Employee whereUpdatedAt($value)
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
    'role',
    'status',
])]
#[Hidden(['mobile', 'mini_appid', 'mini_openid', 'serv_appid', 'serv_openid', 'unionid'])]
class Employee extends Authenticatable
{
    /** @use HasFactory<EmployeeFactory> */
    use HasApiTokens, HasFactory;

    /**
     * Cast employee login timestamps.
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
     * Get this employee's store membership history.
     *
     * @return HasMany<StoreMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(StoreMembership::class);
    }

    /**
     * Get stores created by this employee.
     *
     * @return HasMany<Store, $this>
     */
    public function storesCreated(): HasMany
    {
        return $this->hasMany(Store::class, 'created_by_employee_id');
    }

    /**
     * Get garments entered by this employee.
     *
     * @return HasMany<Garment, $this>
     */
    public function garmentsCreated(): HasMany
    {
        return $this->hasMany(Garment::class, 'created_by_employee_id');
    }

    /**
     * Get AI tasks initiated by this employee.
     *
     * @return HasMany<AiTask, $this>
     */
    public function aiTasks(): HasMany
    {
        return $this->hasMany(AiTask::class, 'created_by_employee_id');
    }

    /**
     * Get subject records created for customers by this employee.
     *
     * @return HasMany<Subject, $this>
     */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class, 'created_by_employee_id');
    }

    /**
     * Get service records created by this employee.
     *
     * @return HasMany<ServiceRecord, $this>
     */
    public function serviceRecords(): HasMany
    {
        return $this->hasMany(ServiceRecord::class, 'created_by_employee_id');
    }

    /**
     * Get invitations created by this employee.
     *
     * @return HasMany<StoreInvitation, $this>
     */
    public function invitationsCreated(): HasMany
    {
        return $this->hasMany(StoreInvitation::class, 'created_by_employee_id');
    }
}
