<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $type
 * @property string $code
 * @property string $label
 * @property int|null $parent_id
 * @property string $status
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read GarmentTaxonomyItem|null $parent
 * @property-read Collection<int, GarmentTaxonomyItem> $children
 */
#[Fillable(['type', 'code', 'label', 'parent_id', 'status', 'sort_order'])]
class GarmentTaxonomyItem extends Model
{
    /**
     * @return BelongsTo<GarmentTaxonomyItem, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(GarmentTaxonomyItem::class, 'parent_id');
    }

    /**
     * @return HasMany<GarmentTaxonomyItem, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(GarmentTaxonomyItem::class, 'parent_id');
    }
}
