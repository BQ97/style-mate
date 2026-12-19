<?php

namespace App\Support;

use App\Models\Garment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class GarmentCatalog
{
    /**
     * @param  Builder<Garment>  $query
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(Builder $query, array $filters): LengthAwarePaginator
    {
        foreach (['category_id', 'color_id', 'source', 'sale_status'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['season_id'])) {
            $query->whereHas('seasonItems', fn (Builder $items): Builder => $items->whereKey($filters['season_id']));
        }

        if (isset($filters['occasion_id'])) {
            $query->whereHas('occasionItems', fn (Builder $items): Builder => $items->whereKey($filters['occasion_id']));
        }

        if (isset($filters['min_price'])) {
            $query->where('price', '>=', $filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $query->where('price', '<=', $filters['max_price']);
        }

        return $query->orderByDesc('id')->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (Garment $garment): array => $this->present($garment));

    }

    /**
     * @return array<string, mixed>
     */
    public function present(Garment $garment): array
    {
        $garment->loadMissing([
            'categoryItem', 'subcategoryItem', 'colorItem', 'secondaryColorItem', 'patternItem',
            'seasonItems', 'occasionItems',
        ]);

        return [
            'id' => $garment->id,
            'store_id' => $garment->store_id,
            'customer_id' => $garment->customer_id,
            'image_ref' => $garment->image_ref,
            'title' => $garment->title,
            'recognition_task_id' => $garment->recognition_task_id,
            'taxonomy_version_id' => $garment->taxonomy_version_id,
            'category_id' => $garment->category_id,
            'category' => $garment->categoryItem?->code,
            'category_label' => $garment->categoryItem?->label,
            'subcategory_id' => $garment->subcategory_id,
            'subcategory' => $garment->subcategoryItem?->code,
            'subcategory_label' => $garment->subcategoryItem?->label,
            'color_id' => $garment->color_id,
            'color' => $garment->colorItem?->code,
            'color_label' => $garment->colorItem?->label,
            'secondary_color_id' => $garment->secondary_color_id,
            'secondary_color' => $garment->secondaryColorItem?->code,
            'secondary_color_label' => $garment->secondaryColorItem?->label,
            'pattern_id' => $garment->pattern_id,
            'pattern' => $garment->patternItem?->code,
            'pattern_label' => $garment->patternItem?->label,
            'gender' => $garment->gender,
            'top_role' => $garment->top_role,
            'seasons' => $garment->seasonItems->pluck('code')->values()->all(),
            'season_ids' => $garment->seasonItems->pluck('id')->values()->all(),
            'season_labels' => $garment->seasonItems->pluck('label')->values()->all(),
            'occasions' => $garment->occasionItems->pluck('code')->values()->all(),
            'occasion_ids' => $garment->occasionItems->pluck('id')->values()->all(),
            'occasion_labels' => $garment->occasionItems->pluck('label')->values()->all(),
            'source' => $garment->source,
            'size' => $garment->size,
            'brand' => $garment->brand,
            'price' => $garment->price,
            'sale_status' => $garment->sale_status,
            'notes' => $garment->notes,
            'created_at' => $garment->created_at,
            'updated_at' => $garment->updated_at,
        ];
    }
}
