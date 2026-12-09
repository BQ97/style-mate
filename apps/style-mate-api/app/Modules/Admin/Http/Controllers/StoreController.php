<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class StoreController extends Controller
{
    /**
     * 分页查询门店，并支持按关键词筛选。
     *
     * @param  StoreIndexRequest  $request  分页参数及可选的门店名称关键词。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('stores', name: 'admin.store.index')]
    public function index(StoreIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 分页查询门店并附带有效成员数量。
        return $this->notImplemented();
    }

    /**
     * 查询门店详情及成员状态汇总。
     *
     * @param  int  $storeId  要查询的门店编号。
     * @param  RouteParametersRequest  $request  已校验的路径参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{store: array<string, mixed>, membership_summary: array<string, int>}}
     */
    #[Get('stores/{storeId}', name: 'admin.store.show')]
    public function show(int $storeId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 返回门店信息及各成员状态数量。
        return $this->notImplemented();
    }
}
