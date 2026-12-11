<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\ProductIndexRequest;
use App\Models\Garment;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;
use App\Support\GarmentCatalog;
use App\Support\StoreProductAccess;
use Illuminate\Pagination\LengthAwarePaginator;

#[RouteGroup('customer')]
#[Middleware(['auth:sanctum', 'customer'])]
class ProductController extends Controller
{
    /**
     * List available products from stores whose service the customer has claimed.
     *
     * @return array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('products', name: 'customer.products.index')]
    public function index(ProductIndexRequest $request, StoreProductAccess $storeProducts, GarmentCatalog $catalog): array
    {
        return [200, $catalog->page(
            Garment::query()->where('source', 'store_product')->where('sale_status', 'available')
                ->whereIn('store_id', $storeProducts->storeIds($request->user())),
            $request->validated(),
        )];
    }
}
