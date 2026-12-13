<?php

namespace App\Models;

use Database\Factories\ManagerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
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
 * @property string $email
 * @property string $password
 * @property string $role
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string $status
 * @property-read Collection<int, PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 *
 * @method static \Database\Factories\ManagerFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereLastLoginAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereMobile($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereNickname($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereRole($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Manager whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['name', 'nickname', 'mobile', 'last_login_at', 'email', 'password', 'role', 'status'])]
#[Hidden(['mobile', 'password', 'remember_token'])]
class Manager extends Authenticatable
{
    /** @use HasFactory<ManagerFactory> */
    use HasApiTokens, HasFactory;

    /**
     * Cast manager timestamps and hash assigned passwords.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
