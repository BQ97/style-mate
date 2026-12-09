<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;

class Paginator extends LengthAwarePaginator
{
    public function toArray()
    {
        return [
            'current_page' => $this->currentPage(),
            'last_page' => $this->lastPage(),
            'per_page' => $this->perPage(),
            'total' => $this->total(),
            'has_more' => $this->hasMorePages(),
            'data' => $this->items->toArray(),
        ];
    }
}
