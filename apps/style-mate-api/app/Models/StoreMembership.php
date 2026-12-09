<?php

namespace App\Models;

use Database\Factories\StoreMembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read \App\Models\Employee|null $employee
 * @property-read \App\Models\Employee|null $reviewedByEmployee
 * @property-read \App\Models\Store|null $store
 * @method static \Database\Factories\StoreMembershipFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoreMembership query()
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
