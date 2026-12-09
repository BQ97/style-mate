<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\ProductIndexRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('employee')]
#[Middleware('auth:sanctum')]
class ProductController extends Controller
{
    /**
     * 查询当前门店可访问的商品。
     *
     * @param  ProductIndexRequest  $request  商品分页、类别、价格和可售状态筛选。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('products', name: 'employee.products.index')]
    public function index(ProductIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验门店成员关系并按筛选条件查询本店商品，不跨店读取。
        return $this->notImplemented();
    }
}
