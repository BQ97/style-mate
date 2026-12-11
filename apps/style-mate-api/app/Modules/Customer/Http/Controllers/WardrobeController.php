<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\GarmentIndexRequest;
use App\Http\Requests\Customer\StoreGarmentRequest;
use App\Http\Requests\Customer\UpdateGarmentRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\Garment;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\GarmentCatalog;
use App\Support\GarmentRecognition;
use App\Support\PrivateImageStore;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

#[RouteGroup('customer')]
#[Middleware(['auth:sanctum', 'customer'])]
class WardrobeController extends Controller
{
    /**
     * 查询当前消费者个人衣橱。
     *
     * @param  GarmentIndexRequest  $request  分页、类别和状态筛选参数。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('wardrobe/items', name: 'customer.wardrobe.index')]
    public function index(GarmentIndexRequest $request, GarmentCatalog $catalog): array
    {
        return [200, $catalog->page(
            Garment::query()->where('customer_id', $request->user()->id),
            $request->validated(),
        )];
    }

    /**
     * 新增个人衣物或保存已确认的识别结果。
     *
     * @param  StoreGarmentRequest  $request  衣物属性和已上传图片引用。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Post('wardrobe/items', name: 'customer.wardrobe.store')]
    public function store(StoreGarmentRequest $request, GarmentCatalog $catalog, PrivateImageStore $images, GarmentRecognition $recognition): array
    {
        $customer = $request->user();
        $attributes = $request->validated();
        $imageRef = $attributes['image_ref'] ?? null;

        if ($imageRef !== null && ! $images->belongsTo($imageRef, 'customers', $customer->id, 'garment')) {
            return [422, '衣物图片引用无效。'];
        }

        return DB::transaction(function () use ($attributes, $imageRef, $customer, $recognition, $catalog): array {
            if ($attributes['source'] === 'recognition' && ($imageRef === null || ! $recognition->eligible($attributes['recognition_task_id'], $imageRef, $customer, null))) {
                return [422, '识别任务不可用于创建该衣物。'];
            }

            $garment = Garment::query()->create([
                ...$attributes,
                'customer_id' => $customer->id,
            ]);

            return [200, ['garment' => $catalog->present($garment)]];
        });
    }

    /**
     * 查询当前消费者个人衣物详情。
     *
     * @param  int  $garmentId  要查询的个人衣物编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Get('wardrobe/items/{garmentId}', name: 'customer.wardrobe.show')]
    public function show(int $garmentId, RouteParametersRequest $request, GarmentCatalog $catalog): array
    {
        $garment = Garment::query()->where('customer_id', $request->user()->id)->find($garmentId);

        if ($garment !== null) {
            Gate::authorize('view', $garment);
        }

        return $garment === null ? [404, '衣物不存在。'] : [200, ['garment' => $catalog->present($garment)]];
    }

    /**
     * 修改当前消费者个人衣物。
     *
     * @param  int  $garmentId  要修改的个人衣物编号。
     * @param  UpdateGarmentRequest  $request  需要更新的衣物字段。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Patch('wardrobe/items/{garmentId}', name: 'customer.wardrobe.update')]
    public function update(int $garmentId, UpdateGarmentRequest $request, GarmentCatalog $catalog, PrivateImageStore $images): array
    {
        $customer = $request->user();
        $garment = Garment::query()->where('customer_id', $customer->id)->find($garmentId);

        if ($garment === null) {
            return [404, '衣物不存在。'];
        }

        Gate::authorize('update', $garment);

        $attributes = Arr::except($request->validated(), ['garmentId']);

        if (isset($attributes['image_ref']) && ! $images->belongsTo($attributes['image_ref'], 'customers', $customer->id, 'garment')) {
            return [422, '衣物图片引用无效。'];
        }

        $garment->fill($attributes);
        $garment->save();

        return [200, ['garment' => $catalog->present($garment)]];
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
        $garment = Garment::query()->where('customer_id', $request->user()->id)->find($garmentId);

        if ($garment === null) {
            return [404, '衣物不存在。'];
        }

        Gate::authorize('delete', $garment);

        $garment->delete();

        return [200, ['garment_id' => $garmentId, 'deleted' => true]];
    }
}
