<?php

namespace App\Models;

use Database\Factories\GarmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property-read Employee|null $createdByEmployee
 * @property-read Customer|null $customer
 * @property-read Collection<int, OutfitItem> $outfitItems
 * @property-read int|null $outfit_items_count
 * @property-read Store|null $store
 *
 * @method static \Database\Factories\GarmentFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Garment withoutTrashed()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'store_id',
    'customer_id',
    'created_by_employee_id',
    'taxonomy_version_id',
    'image_ref',
    'recognition_task_id',
    'category',
    'subcategory',
    'color',
    'secondary_color',
    'pattern',
    'seasons',
    'occasions',
    'source',
    'size',
    'brand',
    'price',
    'sale_status',
    'notes',
])]
class Garment extends Model
{
    /** @use HasFactory<GarmentFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the store owning this garment, when it is a store item.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the customer owning this garment, when it is personal.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the employee who entered a store garment.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get outfit-item snapshots that reference this garment.
     *
     * @return HasMany<OutfitItem, $this>
     */
    public function outfitItems(): HasMany
    {
        return $this->hasMany(OutfitItem::class);
    }

    /**
     * Cast JSON labels, price, and deletion time.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seasons' => 'array',
            'occasions' => 'array',
            'price' => 'decimal:2',
            'deleted_at' => 'datetime',
        ];
    }
}
