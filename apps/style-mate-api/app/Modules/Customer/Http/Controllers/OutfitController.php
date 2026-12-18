<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\OutfitGenerationRequest;
use App\Http\Requests\Customer\OutfitIndexRequest;
use App\Http\Requests\Customer\OutfitStoreRequest;
use App\Http\Requests\Customer\OutfitUpdateRequest;
use App\Http\Requests\Shared\PaginatedRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\ImageReferenceCleaner;
use App\Support\OutfitPlanIssuer;
use App\Support\OutfitStore;
use App\Support\VisualTaskIssuer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

#[RouteGroup('customer')]
#[Middleware(['auth:sanctum', 'customer'])]
class OutfitController extends Controller
{
    /**
     * Persist a selected personal outfit as an editable draft.
     *
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    #[Post('outfits', name: 'customer.outfit.store')]
    public function store(OutfitStoreRequest $request, OutfitStore $outfits): array
    {
        return $outfits->create($request->user(), null, $request->validated());
    }

    /**
     * 创建个人搭配方案生成任务。
     *
     * @param  OutfitGenerationRequest  $request  个人衣物、场合和风格条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}
     */
    #[Post('outfit-generations', name: 'customer.outfit.generate')]
    public function generate(OutfitGenerationRequest $request, OutfitPlanIssuer $plans): array
    {
        return $plans->issue($request->user(), null, $request->validated());
    }

    /**
     * 查询搭配生成任务状态和结果。
     *
     * @param  int  $taskId  要查询的搭配生成任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('outfit-generations/{taskId}', name: 'customer.outfit.generation')]
    public function showGeneration(int $taskId, RouteParametersRequest $request, OutfitPlanIssuer $plans): array
    {
        $task = $plans->find($taskId, $request->user(), null);

        return $task === null ? [404, '搭配任务不存在。'] : [200, $plans->present($task)];
    }

    /**
     * 基于已选方案创建假人穿搭展示图任务。
     *
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string}}
     */
    #[Post('outfits/{outfitId}/mannequin-renders', name: 'customer.outfit.render')]
    public function render(int $outfitId, RouteParametersRequest $request, VisualTaskIssuer $visuals): array
    {
        return $visuals->render($request->user(), null, $outfitId);
    }

    /**
     * 查询本人发起的假人穿搭展示图任务。
     *
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('outfit-renders/{taskId}', name: 'customer.outfit.render-status')]
    public function showRender(int $taskId, RouteParametersRequest $request, VisualTaskIssuer $visuals): array
    {
        $task = $visuals->find($taskId, $request->user(), null, 'mannequin_render');

        return $task === null ? [404, '展示图任务不存在。'] : [200, $visuals->present($task)];
    }

    /**
     * 查询当前消费者保存的搭配方案。
     *
     * @param  OutfitIndexRequest  $request  分页、状态和收藏筛选参数。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('outfits', name: 'customer.outfit.index')]
    public function index(OutfitIndexRequest $request, OutfitStore $outfits): array
    {
        return [200, $outfits->page($outfits->visible($request->user(), null), $request->validated())];
    }

    /**
     * 查询个人搭配方案详情。
     *
     * @param  int  $outfitId  要查询的个人搭配方案编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>, items: list<array<string, mixed>>}}
     */
    #[Get('outfits/{outfitId}', name: 'customer.outfit.show')]
    public function show(int $outfitId, RouteParametersRequest $request, OutfitStore $outfits): array
    {
        $outfit = $outfits->visible($request->user(), null)->find($outfitId);

        if ($outfit !== null) {
            Gate::authorize('view', $outfit);
        }

        return $outfit === null ? [404, '方案不存在。'] : [200, $outfits->present($outfit)];
    }

    /**
     * 查询本人创建的方案假人图和试穿结果，按生成顺序分页。
     *
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('outfits/{outfitId}/results', name: 'customer.outfit.results')]
    public function results(int $outfitId, PaginatedRequest $request, OutfitStore $outfits, VisualTaskIssuer $visuals): array
    {
        $customer = $request->user();
        $outfit = $outfits->visible($customer, null)->find($outfitId);

        if ($outfit === null) {
            return [404, '方案不存在。'];
        }

        Gate::authorize('view', $outfit);

        return [200, $visuals->resultsForOutfit($customer, null, $outfit->id, $request->validated())];
    }

    /**
     * 修改当前消费者个人搭配方案。
     *
     * @param  int  $outfitId  要修改的个人搭配方案编号。
     * @param  OutfitUpdateRequest  $request  需要更新的标题、说明或条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>}}
     */
    #[Patch('outfits/{outfitId}', name: 'customer.outfit.update')]
    public function update(int $outfitId, OutfitUpdateRequest $request, OutfitStore $outfits): array
    {
        $customer = $request->user();
        $outfit = $outfits->visible($customer, null)->find($outfitId);

        return $outfit === null ? [404, '方案不存在。'] : $outfits->update($outfit, $customer, null, $request->validated());
    }

    #[Post('outfits/{outfitId}/save', name: 'customer.outfit.save')]
    public function save(int $outfitId, RouteParametersRequest $request, OutfitStore $outfits): array
    {
        $outfit = $outfits->visible($request->user(), null)->find($outfitId);

        if ($outfit !== null) {
            Gate::authorize('save', $outfit);
        }

        return $outfit === null ? [404, '方案不存在。'] : $outfits->saveCustomer($outfit);
    }

    /**
     * 删除当前消费者个人搭配方案。
     *
     * @param  int  $outfitId  要删除的个人搭配方案编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, deleted: bool}}
     */
    #[Delete('outfits/{outfitId}', name: 'customer.outfit.destroy')]
    public function destroy(int $outfitId, RouteParametersRequest $request, OutfitStore $outfits, ImageReferenceCleaner $imageReferences): array
    {
        $outfit = $outfits->visible($request->user(), null)->find($outfitId);

        if ($outfit === null) {
            return [404, '方案不存在。'];
        }

        Gate::authorize('delete', $outfit);

        $imageRef = $outfit->mannequin_image_ref;
        $outfit->favorited_at = null;
        $outfit->save();
        $outfit->delete();
        $imageReferences->deleteIfUnreferenced($imageRef);

        return [200, ['outfit_id' => $outfit->id, 'deleted' => true]];
    }

    /**
     * 收藏个人搭配方案。
     *
     * @param  int  $outfitId  要收藏的个人搭配方案编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, favorited: bool, favorited_at: Carbon|null}}
     */
    #[Post('outfits/{outfitId}/favorites', name: 'customer.outfit.favorite')]
    public function favorite(int $outfitId, RouteParametersRequest $request, OutfitStore $outfits): array
    {
        $outfit = $outfits->visible($request->user(), null)->find($outfitId);

        if ($outfit === null) {
            return [404, '方案不存在。'];
        }

        Gate::authorize('view', $outfit);

        return $outfits->favoriteCustomer($outfit);
    }

    /**
     * 取消收藏个人搭配方案。
     *
     * @param  int  $outfitId  要取消收藏的个人搭配方案编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, favorited: bool, favorited_at: Carbon|null}}
     */
    #[Delete('outfits/{outfitId}/favorites', name: 'customer.outfit.unfavorite')]
    public function unfavorite(int $outfitId, RouteParametersRequest $request, OutfitStore $outfits): array
    {
        $outfit = $outfits->visible($request->user(), null)->find($outfitId);

        if ($outfit === null) {
            return [404, '方案不存在。'];
        }

        Gate::authorize('view', $outfit);

        return $outfits->unfavoriteCustomer($outfit);
    }
}
