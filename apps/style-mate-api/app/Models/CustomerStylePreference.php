<?php

namespace App\Models;

use App\Support\TaxonomyReference;
use Database\Factories\CustomerStylePreferenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $customer_id
 * @property list<string> $occasions
 * @property list<string> $preferred_colors
 * @property list<string> $avoided_colors
 * @property list<string> $seasons
 * @property list<int> $occasion_ids
 * @property list<int> $preferred_color_ids
 * @property list<int> $avoided_color_ids
 * @property list<int> $season_ids
 * @property list<string> $occasion_labels
 * @property list<string> $preferred_color_labels
 * @property list<string> $avoided_color_labels
 * @property list<string> $season_labels
 * @property array<array-key, mixed> $styles
 * @property numeric|null $budget_max
 * @property array<array-key, mixed> $size_preferences
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Customer $customer
 * @property-read Collection<int, GarmentTaxonomyItem> $occasionItems
 * @property-read Collection<int, GarmentTaxonomyItem> $preferredColorItems
 * @property-read Collection<int, GarmentTaxonomyItem> $avoidedColorItems
 * @property-read Collection<int, GarmentTaxonomyItem> $seasonItems
 *
 * @method static \Database\Factories\CustomerStylePreferenceFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerStylePreference query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'occasions',
    'styles',
    'preferred_colors',
    'avoided_colors',
    'seasons',
    'occasion_ids',
    'preferred_color_ids',
    'avoided_color_ids',
    'season_ids',
    'budget_max',
    'size_preferences',
])]
class CustomerStylePreference extends Model
{
    /** @use HasFactory<CustomerStylePreferenceFactory> */
    use HasFactory;

    protected $primaryKey = 'customer_id';

    public $incrementing = false;

    /** @var list<int>|null */
    private ?array $pendingOccasionIds = null;

    /** @var list<int>|null */
    private ?array $pendingPreferredColorIds = null;

    /** @var list<int>|null */
    private ?array $pendingAvoidedColorIds = null;

    /** @var list<int>|null */
    private ?array $pendingSeasonIds = null;

    protected static function booted(): void
    {
        static::saved(function (CustomerStylePreference $preference): void {
            if ($preference->pendingOccasionIds !== null) {
                $preference->occasionItems()->sync($preference->pendingOccasionIds);
                $preference->unsetRelation('occasionItems');
                $preference->pendingOccasionIds = null;
            }

            if ($preference->pendingPreferredColorIds !== null) {
                $preference->preferredColorItems()->sync($preference->pendingPreferredColorIds);
                $preference->unsetRelation('preferredColorItems');
                $preference->pendingPreferredColorIds = null;
            }

            if ($preference->pendingAvoidedColorIds !== null) {
                $preference->avoidedColorItems()->sync($preference->pendingAvoidedColorIds);
                $preference->unsetRelation('avoidedColorItems');
                $preference->pendingAvoidedColorIds = null;
            }

            if ($preference->pendingSeasonIds !== null) {
                $preference->seasonItems()->sync($preference->pendingSeasonIds);
                $preference->unsetRelation('seasonItems');
                $preference->pendingSeasonIds = null;
            }

        });
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsToMany<GarmentTaxonomyItem, $this>
     */
    public function occasionItems(): BelongsToMany
    {
        return $this->belongsToMany(GarmentTaxonomyItem::class, 'customer_preference_occasions', 'customer_id', 'taxonomy_item_id');
    }

    /**
     * @return BelongsToMany<GarmentTaxonomyItem, $this>
     */
    public function preferredColorItems(): BelongsToMany
    {
        return $this->belongsToMany(GarmentTaxonomyItem::class, 'customer_preference_preferred_colors', 'customer_id', 'taxonomy_item_id');
    }

    /**
     * @return BelongsToMany<GarmentTaxonomyItem, $this>
     */
    public function avoidedColorItems(): BelongsToMany
    {
        return $this->belongsToMany(GarmentTaxonomyItem::class, 'customer_preference_avoided_colors', 'customer_id', 'taxonomy_item_id');
    }

    /**
     * @return BelongsToMany<GarmentTaxonomyItem, $this>
     */
    public function seasonItems(): BelongsToMany
    {
        return $this->belongsToMany(GarmentTaxonomyItem::class, 'customer_preference_seasons', 'customer_id', 'taxonomy_item_id');
    }

    /**
     * @return list<string>
     */
    public function getOccasionsAttribute(): array
    {
        return $this->pendingCodes($this->pendingOccasionIds, 'occasion', $this->occasionItems);
    }

    /**
     * @return list<string>
     */
    public function getPreferredColorsAttribute(): array
    {
        return $this->pendingCodes($this->pendingPreferredColorIds, 'color', $this->preferredColorItems);
    }

    /**
     * @return list<string>
     */
    public function getAvoidedColorsAttribute(): array
    {
        return $this->pendingCodes($this->pendingAvoidedColorIds, 'color', $this->avoidedColorItems);
    }

    /**
     * @return list<string>
     */
    public function getSeasonsAttribute(): array
    {
        return $this->pendingCodes($this->pendingSeasonIds, 'season', $this->seasonItems);
    }

    /**
     * @return list<int>
     */
    public function getOccasionIdsAttribute(): array
    {
        return $this->pendingOccasionIds ?? $this->occasionItems->pluck('id')->values()->all();
    }

    /**
     * @return list<int>
     */
    public function getPreferredColorIdsAttribute(): array
    {
        return $this->pendingPreferredColorIds ?? $this->preferredColorItems->pluck('id')->values()->all();
    }

    /**
     * @return list<int>
     */
    public function getAvoidedColorIdsAttribute(): array
    {
        return $this->pendingAvoidedColorIds ?? $this->avoidedColorItems->pluck('id')->values()->all();
    }

    /**
     * @return list<int>
     */
    public function getSeasonIdsAttribute(): array
    {
        return $this->pendingSeasonIds ?? $this->seasonItems->pluck('id')->values()->all();
    }

    /**
     * @return list<string>
     */
    public function getOccasionLabelsAttribute(): array
    {
        return $this->occasionItems->pluck('label')->values()->all();
    }

    /**
     * @return list<string>
     */
    public function getPreferredColorLabelsAttribute(): array
    {
        return $this->preferredColorItems->pluck('label')->values()->all();
    }

    /**
     * @return list<string>
     */
    public function getAvoidedColorLabelsAttribute(): array
    {
        return $this->avoidedColorItems->pluck('label')->values()->all();
    }

    /**
     * @return list<string>
     */
    public function getSeasonLabelsAttribute(): array
    {
        return $this->seasonItems->pluck('label')->values()->all();
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setOccasionsAttribute(?array $value): void
    {
        $this->pendingOccasionIds = TaxonomyReference::ids('occasion', $value ?? []);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setPreferredColorsAttribute(?array $value): void
    {
        $this->pendingPreferredColorIds = TaxonomyReference::ids('color', $value ?? []);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setAvoidedColorsAttribute(?array $value): void
    {
        $this->pendingAvoidedColorIds = TaxonomyReference::ids('color', $value ?? []);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setSeasonsAttribute(?array $value): void
    {
        $this->pendingSeasonIds = TaxonomyReference::ids('season', $value ?? []);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setOccasionIdsAttribute(?array $value): void
    {
        $this->pendingOccasionIds = TaxonomyReference::ids('occasion', $value ?? []);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setPreferredColorIdsAttribute(?array $value): void
    {
        $this->pendingPreferredColorIds = TaxonomyReference::ids('color', $value ?? []);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setAvoidedColorIdsAttribute(?array $value): void
    {
        $this->pendingAvoidedColorIds = TaxonomyReference::ids('color', $value ?? []);
    }

    /**
     * @param  array<int, int|string>|null  $value
     */
    public function setSeasonIdsAttribute(?array $value): void
    {
        $this->pendingSeasonIds = TaxonomyReference::ids('season', $value ?? []);
    }

    /**
     * @param  list<int>|null  $pending
     * @param  Collection<int, GarmentTaxonomyItem>  $items
     * @return list<string>
     */
    private function pendingCodes(?array $pending, string $type, $items): array
    {
        if ($pending !== null) {
            return TaxonomyReference::codes($type, $pending);
        }

        return $items->pluck('code')->values()->all();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'styles' => 'array',
            'budget_max' => 'decimal:2',
            'size_preferences' => 'array',
        ];
    }
}
