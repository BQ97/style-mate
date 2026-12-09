<?php

namespace App\Models;

use Database\Factories\OutfitItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read \App\Models\Garment|null $garment
 * @property-read \App\Models\Outfit|null $outfit
 * @method static \Database\Factories\OutfitItemFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem query()
 * @mixin \Eloquent
 */
#[Fillable(['outfit_id', 'garment_id', 'item_snapshot', 'position'])]
class OutfitItem extends Model
{
    public $timestamps = false;

    /** @use HasFactory<OutfitItemFactory> */
    use HasFactory;

    /**
     * Get the outfit containing this item.
     *
     * @return BelongsTo<Outfit, $this>
     */
    public function outfit(): BelongsTo
    {
        return $this->belongsTo(Outfit::class);
    }

    /**
     * Get the current garment record, if it has not been deleted.
     *
     * @return BelongsTo<Garment, $this>
     */
    public function garment(): BelongsTo
    {
        return $this->belongsTo(Garment::class);
    }

    /**
     * Cast the persisted item snapshot.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_snapshot' => 'array',
        ];
    }
}
