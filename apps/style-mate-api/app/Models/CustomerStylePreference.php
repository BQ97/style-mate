<?php

namespace App\Models;

use Database\Factories\CustomerStylePreferenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
