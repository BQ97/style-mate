<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\GarmentIndexRequest;
use App\Http\Requests\Employee\StoreGarmentRequest;
use App\Http\Requests\Employee\UpdateStoreGarmentRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('employee')]
#[Middleware('auth:sanctum')]
class WardrobeController extends Controller
{
    /**
     * 查询当前门店共享衣橱。
     *
     * @param  GarmentIndexRequest  $request  分页、类别和状态筛选参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('wardrobe/items', name: 'employee.wardrobe.index')]
    public function index(GarmentIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验门店成员关系并按类别、颜色、季节等条件查询本店衣物。
        return $this->notImplemented();
    }

    /**
     * 新增当前门店衣物或保存已确认的识别结果。
     *
     * @param  StoreGarmentRequest  $request  衣物属性和已上传图片引用。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Post('wardrobe/items', name: 'employee.wardrobe.store')]
    public function store(StoreGarmentRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验衣物字段和图片引用，设置当前门店归属并创建衣物。
        return $this->notImplemented();
    }

    /**
     * 查询当前门店衣物详情。
     *
     * @param  int  $garmentId  要查询的门店衣物编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Get('wardrobe/items/{garmentId}', name: 'employee.wardrobe.show')]
    public function show(int $garmentId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验衣物属于当前门店后返回详情。
        return $this->notImplemented();
    }

    /**
     * 修改当前门店衣物。
     *
     * @param  int  $garmentId  要修改的门店衣物编号。
     * @param  UpdateStoreGarmentRequest  $request  需要更新的衣物字段。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Patch('wardrobe/items/{garmentId}', name: 'employee.wardrobe.update')]
    public function update(int $garmentId, UpdateStoreGarmentRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验可修改字段和门店归属后更新衣物。
        return $this->notImplemented();
    }

    /**
     * 删除当前门店衣物。
     *
     * @param  int  $garmentId  要删除的门店衣物编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment_id: int, deleted: bool}}
     */
    #[Delete('wardrobe/items/{garmentId}', name: 'employee.wardrobe.destroy')]
    public function destroy(int $garmentId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验门店归属并软删除衣物，不破坏历史方案快照。
        return $this->notImplemented();
    }
}
