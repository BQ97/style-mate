<?php

namespace App\Models;

use Database\Factories\OutfitItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id 搭配单品记录唯一标识
 * @property int $outfit_id 所属搭配方案 ID
 * @property int|null $garment_id 来源衣物 ID；衣物删除后为空
 * @property array<array-key, mixed> $item_snapshot 单品展示快照，保留历史信息
 * @property int $position 单品在方案中的排序位置
 * @property-read Garment|null $garment
 * @property-read Outfit|null $outfit
 *
 * @method static \Database\Factories\OutfitItemFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem whereGarmentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem whereItemSnapshot($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem whereOutfitId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutfitItem wherePosition($value)
 *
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
