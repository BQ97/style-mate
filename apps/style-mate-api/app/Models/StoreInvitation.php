<?php

namespace App\Models;

use Database\Factories\StoreInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read \App\Models\Employee|null $createdByEmployee
 * @property-read \App\Models\Store|null $store
 * @property-read \App\Models\Employee|null $usedByEmployee
 * @method static \Database\Factories\StoreInvitationFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreInvitation query()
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
