<?php

namespace App\Models;

use Database\Factories\AiTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property-read Customer|null $createdByCustomer
 * @property-read Employee|null $createdByEmployee
 * @property-read Outfit|null $outfit
 * @property-read Store|null $store
 *
 * @method static \Database\Factories\AiTaskFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask withoutTrashed()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'created_by_employee_id',
    'created_by_customer_id',
    'store_id',
    'outfit_id',
    'taxonomy_version_id',
    'task_type',
    'operation',
    'status',
    'is_simulated',
    'input',
    'result',
    'error_message',
    'error_code',
])]
class AiTask extends Model
{
    /** @use HasFactory<AiTaskFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the employee who initiated this task, if any.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get the customer who initiated this task, if any.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function createdByCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'created_by_customer_id');
    }

    /**
     * Get the store associated with this employee task, if any.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the outfit associated with a render or try-on task.
     *
     * @return BelongsTo<Outfit, $this>
     */
    public function outfit(): BelongsTo
    {
        return $this->belongsTo(Outfit::class);
    }

    /**
     * Cast task payload, simulation flag, and deletion time.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
            'input' => 'array',
            'result' => 'array',
            'deleted_at' => 'datetime',
        ];
    }
}
