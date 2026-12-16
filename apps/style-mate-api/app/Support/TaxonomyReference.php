<?php

namespace App\Support;

use App\Models\GarmentTaxonomyItem;
use Illuminate\Support\Collection;

class TaxonomyReference
{
    /**
     * @param  array<int, int|string>  $values
     * @return list<int>
     */
    public static function ids(string $type, array $values): array
    {
        $ids = [];

        foreach ($values as $value) {
            $id = is_int($value) || ctype_digit((string) $value)
                ? self::existingId($type, (int) $value)
                : self::idByCode($type, (string) $value);

            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    public static function idByCode(string $type, ?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        $id = GarmentTaxonomyItem::query()->where('type', $type)->where('code', $code)->value('id');

        return $id === null ? null : (int) $id;
    }

    public static function existingId(string $type, int $id): ?int
    {
        $id = GarmentTaxonomyItem::query()->where('type', $type)->whereKey($id)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @param  array<int, int>  $ids
     * @return list<string>
     */
    public static function codes(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return GarmentTaxonomyItem::query()->where('type', $type)->whereIn('id', $ids)
            ->orderBy('sort_order')->orderBy('id')->pluck('code')->all();
    }

    /**
     * @param  array<int, int>  $ids
     * @return list<string>
     */
    public static function labels(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return GarmentTaxonomyItem::query()->where('type', $type)->whereIn('id', $ids)
            ->orderBy('sort_order')->orderBy('id')->pluck('label')->all();
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<string, int|null>
     */
    public static function idsByCodes(string $type, array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        return GarmentTaxonomyItem::query()->where('type', $type)->whereIn('code', $codes)
            ->pluck('id', 'code')->all();
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<string, string>
     */
    public static function labelsByCodes(string $type, array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        return GarmentTaxonomyItem::query()->where('type', $type)->whereIn('code', $codes)
            ->pluck('label', 'code')->all();
    }

    /**
     * @param  Collection<int, mixed>  $items
     * @return list<array{id: int, code: string, label: string}>
     */
    public static function options(Collection $items): array
    {
        return $items->map(fn (GarmentTaxonomyItem $item): array => [
            'id' => $item->id,
            'code' => $item->code,
            'label' => $item->label,
        ])->values()->all();
    }
}
