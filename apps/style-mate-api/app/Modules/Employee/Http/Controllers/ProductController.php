<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\ProductIndexRequest;
use App\Models\Garment;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;
use App\Support\CurrentStore;
use App\Support\GarmentCatalog;
use Illuminate\Pagination\LengthAwarePaginator;

#[RouteGroup('employee')]
#[Middleware(['auth:sanctum', 'employee'])]
class ProductController extends Controller
{
    /**
     * 查询当前门店可访问的商品。
     *
     * @param  ProductIndexRequest  $request  商品分页、类别、价格和可售状态筛选。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('products', name: 'employee.products.index')]
    public function index(ProductIndexRequest $request, CurrentStore $currentStore, GarmentCatalog $catalog): array
    {
        $storeId = $currentStore->id($request->user());

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        return [200, $catalog->page(
            Garment::query()->where('store_id', $storeId)->where('source', 'store_product'),
            $request->validated(),
        )];
    }
}
