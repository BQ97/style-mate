<?php

namespace App\Models;

use Database\Factories\CustomerStylePreferenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $customer_id
 * @property array<array-key, mixed> $occasions
 * @property array<array-key, mixed> $styles
 * @property array<array-key, mixed> $preferred_colors
 * @property array<array-key, mixed> $avoided_colors
 * @property array<array-key, mixed> $seasons
 * @property numeric|null $budget_max
 * @property array<array-key, mixed> $size_preferences
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Customer $customer
 *
 * @method static \Database\Factories\CustomerStylePreferenceFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference whereAvoidedColors($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference whereBudgetMax($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference whereOccasions($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference wherePreferredColors($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference whereSeasons($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference whereSizePreferences($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference whereStyles($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['occasions', 'styles', 'preferred_colors', 'avoided_colors', 'seasons', 'budget_max', 'size_preferences'])]
class CustomerStylePreference extends Model
{
    /** @use HasFactory<CustomerStylePreferenceFactory> */
    use HasFactory;

    protected $primaryKey = 'customer_id';

    public $incrementing = false;

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occasions' => 'array',
            'styles' => 'array',
            'preferred_colors' => 'array',
            'avoided_colors' => 'array',
            'seasons' => 'array',
            'budget_max' => 'decimal:2',
            'size_preferences' => 'array',
        ];
    }
}
