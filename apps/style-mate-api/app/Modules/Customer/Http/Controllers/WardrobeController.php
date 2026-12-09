<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\GarmentIndexRequest;
use App\Http\Requests\Customer\StoreGarmentRequest;
use App\Http\Requests\Customer\UpdateGarmentRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('customer')]
#[Middleware('auth:sanctum')]
class WardrobeController extends Controller
{
    /**
     * 查询当前消费者个人衣橱。
     *
     * @param  GarmentIndexRequest  $request  分页、类别和状态筛选参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('wardrobe/items', name: 'customer.wardrobe.index')]
    public function index(GarmentIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 仅按当前消费者 ID 查询个人衣物并应用筛选条件。
        return $this->notImplemented();
    }

    /**
     * 新增个人衣物或保存已确认的识别结果。
     *
     * @param  StoreGarmentRequest  $request  衣物属性和已上传图片引用。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Post('wardrobe/items', name: 'customer.wardrobe.store')]
    public function store(StoreGarmentRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验衣物字段和图片引用，设置当前消费者归属并创建衣物。
        return $this->notImplemented();
    }

    /**
     * 查询当前消费者个人衣物详情。
     *
     * @param  int  $garmentId  要查询的个人衣物编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Get('wardrobe/items/{garmentId}', name: 'customer.wardrobe.show')]
    public function show(int $garmentId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验衣物属于当前消费者后返回详情。
        return $this->notImplemented();
    }

    /**
     * 修改当前消费者个人衣物。
     *
     * @param  int  $garmentId  要修改的个人衣物编号。
     * @param  UpdateGarmentRequest  $request  需要更新的衣物字段。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Patch('wardrobe/items/{garmentId}', name: 'customer.wardrobe.update')]
    public function update(int $garmentId, UpdateGarmentRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验可修改字段和个人归属后更新衣物。
        return $this->notImplemented();
    }

    /**
     * 删除当前消费者个人衣物。
     *
     * @param  int  $garmentId  要删除的个人衣物编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment_id: int, deleted: bool}}
     */
    #[Delete('wardrobe/items/{garmentId}', name: 'customer.wardrobe.destroy')]
    public function destroy(int $garmentId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验个人归属并软删除衣物，按规则处理历史方案展示。
        return $this->notImplemented();
    }
}
