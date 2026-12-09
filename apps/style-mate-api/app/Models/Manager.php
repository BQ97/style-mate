<?php

namespace App\Models;

use Database\Factories\ManagerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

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
