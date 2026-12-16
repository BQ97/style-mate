<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\GarmentIndexRequest;
use App\Http\Requests\Employee\StoreGarmentRequest;
use App\Http\Requests\Employee\UpdateStoreGarmentRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\AiTask;
use App\Models\Garment;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\CurrentStore;
use App\Support\GarmentCatalog;
use App\Support\GarmentRecognition;
use App\Support\GarmentTaxonomy;
use App\Support\ImageReferenceCleaner;
use App\Support\PublicImageStore;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

#[RouteGroup('employee')]
#[Middleware(['auth:sanctum', 'employee'])]
class WardrobeController extends Controller
{
    /**
     * 查询当前门店共享衣橱。
     *
     * @param  GarmentIndexRequest  $request  分页、类别和状态筛选参数。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('wardrobe/items', name: 'employee.wardrobe.index')]
    public function index(GarmentIndexRequest $request, CurrentStore $currentStore, GarmentCatalog $catalog): array
    {
        $storeId = $currentStore->id($request->user());

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        return [200, $catalog->page(Garment::query()->where('store_id', $storeId), $request->validated())];
    }

    /**
     * 新增当前门店衣物或保存已确认的识别结果。
     *
     * @param  StoreGarmentRequest  $request  衣物属性和已上传图片引用。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Post('wardrobe/items', name: 'employee.wardrobe.store')]
    public function store(StoreGarmentRequest $request, CurrentStore $currentStore, GarmentCatalog $catalog, GarmentRecognition $recognition, PublicImageStore $images, GarmentTaxonomy $taxonomy): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $attributes = $request->validated();
        $imageRef = $attributes['image_ref'] ?? null;
        $taxonomyVersionId = $taxonomy->publishedVersionId();

        if ($taxonomyVersionId === null || ! $taxonomy->acceptsGarmentAttributes($attributes, $taxonomyVersionId)) {
            return [422, '衣物分类或标签不符合当前已发布规则。'];
        }

        if (! $images->uploadedImageExists($imageRef)) {
            return [422, '衣物图片引用无效。'];
        }

        if ($attributes['source'] !== 'store_product' && (($attributes['price'] ?? null) !== null || ($attributes['sale_status'] ?? null) !== null)) {
            return [422, '价格和可售状态仅适用于门店商品。'];
        }

        if ($attributes['source'] === 'store_product') {
            $attributes['sale_status'] ??= 'unknown';
        }

        if (! $taxonomy->isTopCategory($attributes['category_id'])) {
            if (($attributes['top_role'] ?? null) !== null) {
                return [422, '上身穿着角色仅适用于上衣和外套。'];
            }

            $attributes['top_role'] = null;
        }

        return DB::transaction(function () use ($attributes, $imageRef, $employee, $storeId, $recognition, $catalog, $taxonomy, $taxonomyVersionId): array {
            $garmentTaxonomyVersionId = $taxonomyVersionId;

            $recognitionTaskId = $attributes['recognition_task_id'] ?? null;
            if ($recognitionTaskId !== null) {
                if (! $recognition->eligible($recognitionTaskId, $imageRef, $employee, $storeId)) {
                    return [422, '识别任务不可用于创建该衣物。'];
                }

                $recognitionTask = AiTask::query()->find($recognitionTaskId);
                $garmentTaxonomyVersionId = $recognitionTask?->taxonomy_version_id ?? $taxonomyVersionId;

                if (! $taxonomy->acceptsGarmentAttributes($attributes, $garmentTaxonomyVersionId)) {
                    return [422, '识别结果不符合其分类规则版本。'];
                }
            }

            $garment = Garment::query()->create([
                ...$attributes,
                'store_id' => $storeId,
                'created_by_employee_id' => $employee->id,
                'taxonomy_version_id' => $garmentTaxonomyVersionId,
            ]);

            return [200, ['garment' => $catalog->present($garment)]];
        });
    }

    /**
     * 查询当前门店衣物详情。
     *
     * @param  int  $garmentId  要查询的门店衣物编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Get('wardrobe/items/{garmentId}', name: 'employee.wardrobe.show')]
    public function show(int $garmentId, RouteParametersRequest $request, CurrentStore $currentStore, GarmentCatalog $catalog): array
    {
        $storeId = $currentStore->id($request->user());

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $garment = Garment::query()->where('store_id', $storeId)->find($garmentId);

        if ($garment !== null) {
            Gate::authorize('view', $garment);
        }

        return $garment === null ? [404, '衣物不存在。'] : [200, ['garment' => $catalog->present($garment)]];
    }

    /**
     * 修改当前门店衣物。
     *
     * @param  int  $garmentId  要修改的门店衣物编号。
     * @param  UpdateStoreGarmentRequest  $request  需要更新的衣物字段。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}
     */
    #[Patch('wardrobe/items/{garmentId}', name: 'employee.wardrobe.update')]
    public function update(int $garmentId, UpdateStoreGarmentRequest $request, CurrentStore $currentStore, GarmentCatalog $catalog, PublicImageStore $images, ImageReferenceCleaner $imageReferences, GarmentTaxonomy $taxonomy): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $garment = Garment::query()->where('store_id', $storeId)->find($garmentId);

        if ($garment === null) {
            return [404, '衣物不存在。'];
        }

        Gate::authorize('update', $garment);

        $attributes = Arr::except($request->validated(), ['garmentId']);

        if (isset($attributes['image_ref']) && ! $images->uploadedImageExists($attributes['image_ref'])) {
            return [422, '衣物图片引用无效。'];
        }

        $effectiveCategoryId = $attributes['category_id'] ?? $garment->category_id;

        if (! $taxonomy->isTopCategory($effectiveCategoryId)) {
            if (($attributes['top_role'] ?? null) !== null) {
                return [422, '上身穿着角色仅适用于上衣和外套。'];
            }

            $attributes['top_role'] = null;
        }

        $previousImageRef = array_key_exists('image_ref', $attributes) ? $garment->image_ref : null;
        $taxonomyFields = ['category_id', 'subcategory_id', 'color_id', 'secondary_color_id', 'pattern_id'];
        $taxonomyListFields = ['season_ids', 'occasion_ids'];

        if (array_intersect([...$taxonomyFields, ...$taxonomyListFields], array_keys($attributes)) !== []) {
            $taxonomyVersionId = $taxonomy->publishedVersionId();
            $mergedAttributes = array_merge(
                $garment->only($taxonomyFields),
                ['season_ids' => $garment->season_ids, 'occasion_ids' => $garment->occasion_ids],
                Arr::only($attributes, [...$taxonomyFields, ...$taxonomyListFields]),
            );

            if ($taxonomyVersionId === null || ! $taxonomy->acceptsGarmentAttributes($mergedAttributes, $taxonomyVersionId)) {
                return [422, '衣物分类或标签不符合当前已发布规则。'];
            }

            $attributes['taxonomy_version_id'] = $taxonomyVersionId;
        }

        if ($garment->source !== 'store_product' && (array_key_exists('price', $attributes) || array_key_exists('sale_status', $attributes))) {
            return [422, '价格和可售状态仅适用于门店商品。'];
        }

        $garment->fill($attributes);
        $garment->save();
        $imageReferences->deleteIfUnreferenced($previousImageRef === $garment->image_ref ? null : $previousImageRef);

        return [200, ['garment' => $catalog->present($garment)]];
    }

    /**
     * 删除当前门店衣物。
     *
     * @param  int  $garmentId  要删除的门店衣物编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{garment_id: int, deleted: bool}}
     */
    #[Delete('wardrobe/items/{garmentId}', name: 'employee.wardrobe.destroy')]
    public function destroy(int $garmentId, RouteParametersRequest $request, CurrentStore $currentStore, ImageReferenceCleaner $imageReferences): array
    {
        $storeId = $currentStore->id($request->user());

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $garment = Garment::query()->where('store_id', $storeId)->find($garmentId);

        if ($garment === null) {
            return [404, '衣物不存在。'];
        }

        Gate::authorize('delete', $garment);

        $imageRef = $garment->image_ref;
        $garment->delete();
        $imageReferences->deleteIfUnreferenced($imageRef);

        return [200, ['garment_id' => $garmentId, 'deleted' => true]];
    }
}
