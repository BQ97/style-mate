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
        foreach (['category', 'color', 'source', 'sale_status'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['season'])) {
            $query->whereJsonContains('seasons', $filters['season']);
        }

        if (isset($filters['occasion'])) {
            $query->whereJsonContains('occasions', $filters['occasion']);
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
        return $garment->only([
            'id', 'store_id', 'customer_id', 'image_ref', 'recognition_task_id',
            'category', 'subcategory', 'color', 'secondary_color', 'pattern',
            'gender', 'top_role', 'seasons', 'occasions', 'source', 'size', 'brand', 'price',
            'sale_status', 'notes', 'created_at', 'updated_at',
        ]);
    }
}
