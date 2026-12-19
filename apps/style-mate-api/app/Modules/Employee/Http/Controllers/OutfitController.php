<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\OutfitGenerationRequest;
use App\Http\Requests\Employee\OutfitIndexRequest;
use App\Http\Requests\Employee\OutfitStoreRequest;
use App\Http\Requests\Employee\OutfitUpdateRequest;
use App\Http\Requests\Employee\SaveOutfitRequest;
use App\Http\Requests\Shared\PaginatedRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\CurrentStore;
use App\Support\OutfitPlanIssuer;
use App\Support\OutfitStore;
use App\Support\VisualTaskIssuer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

#[RouteGroup('employee')]
#[Middleware(['auth:sanctum', 'employee'])]
class OutfitController extends Controller
{
    /**
     * 创建搭配方案生成任务。
     *
     * @param  OutfitGenerationRequest  $request  搭配来源、衣物、场合和风格条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}
     */
    #[Post('outfit-generations', name: 'employee.outfit.generate')]
    public function generate(OutfitGenerationRequest $request, CurrentStore $currentStore, OutfitPlanIssuer $plans): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        return $plans->issue($employee, $storeId, $request->validated());
    }

    /**
     * 查询搭配生成任务状态和结果。
     *
     * @param  int  $taskId  要查询的搭配生成任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('outfit-generations/{taskId}', name: 'employee.outfit.generation')]
    public function showGeneration(int $taskId, RouteParametersRequest $request, CurrentStore $currentStore, OutfitPlanIssuer $plans): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $task = $plans->find($taskId, $employee, $storeId);

        return $task === null ? [404, '搭配任务不存在。'] : [200, $plans->present($task)];
    }

    /**
     * 基于已选方案创建假人穿搭展示图任务。
     *
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string}}
     */
    #[Post('outfits/{outfitId}/mannequin-renders', name: 'employee.outfit.render')]
    public function render(int $outfitId, RouteParametersRequest $request, CurrentStore $currentStore, VisualTaskIssuer $visuals): array
    {
        $storeId = $currentStore->id($request->user());

        return $storeId === null ? [403, '当前没有可用门店。']
            : $visuals->render($request->user(), $storeId, $outfitId);
    }

    /**
     * 查询本人发起的假人穿搭展示图任务。
     *
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('outfit-renders/{taskId}', name: 'employee.outfit.render-status')]
    public function showRender(int $taskId, RouteParametersRequest $request, CurrentStore $currentStore, VisualTaskIssuer $visuals): array
    {
        $storeId = $currentStore->id($request->user());

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $task = $visuals->find($taskId, $request->user(), $storeId, 'mannequin_render');

        return $task === null ? [404, '展示图任务不存在。'] : [200, $visuals->present($task)];
    }

    /**
     * 查询当前员工可访问的搭配方案。
     *
     * @param  OutfitIndexRequest  $request  分页和状态筛选参数。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('outfits', name: 'employee.outfit.index')]
    public function index(OutfitIndexRequest $request, CurrentStore $currentStore, OutfitStore $outfits): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        return $storeId === null ? [403, '当前没有可用门店。']
            : [200, $outfits->page($outfits->visible($employee, $storeId), $request->validated())];
    }

    /**
     * 创建当前员工的搭配草稿。
     *
     * @param  OutfitStoreRequest  $request  待保存的搭配标题、说明、条件和衣物快照。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>}}
     */
    #[Post('outfits', name: 'employee.outfit.store')]
    public function store(OutfitStoreRequest $request, CurrentStore $currentStore, OutfitStore $outfits): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        return $storeId === null ? [403, '当前没有可用门店。']
            : $outfits->create($employee, $storeId, $request->validated());
    }

    /**
     * 查询搭配方案详情。
     *
     * @param  int  $outfitId  要查询的搭配方案编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>, items: list<array<string, mixed>>}}
     */
    #[Get('outfits/{outfitId}', name: 'employee.outfit.show')]
    public function show(int $outfitId, RouteParametersRequest $request, CurrentStore $currentStore, OutfitStore $outfits): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $outfit = $outfits->visible($employee, $storeId)->find($outfitId);

        if ($outfit !== null) {
            Gate::authorize('view', $outfit);
        }

        return $outfit === null ? [404, '方案不存在。'] : [200, $outfits->present($outfit)];
    }

    /**
     * 查询当前员工创建的方案假人图和试穿结果，按生成顺序分页。
     *
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('outfits/{outfitId}/results', name: 'employee.outfit.results')]
    public function results(int $outfitId, PaginatedRequest $request, CurrentStore $currentStore, OutfitStore $outfits, VisualTaskIssuer $visuals): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $outfit = $outfits->visible($employee, $storeId)->find($outfitId);

        if ($outfit === null) {
            return [404, '方案不存在。'];
        }

        Gate::authorize('view', $outfit);

        return [200, $visuals->resultsForOutfit($employee, $storeId, $outfit->id, $request->validated())];
    }

    /**
     * 修改尚未保存的搭配草稿。
     *
     * @param  int  $outfitId  要修改的搭配方案编号。
     * @param  OutfitUpdateRequest  $request  需要更新的标题、说明或条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>}}
     */
    #[Patch('outfits/{outfitId}', name: 'employee.outfit.update')]
    public function update(int $outfitId, OutfitUpdateRequest $request, CurrentStore $currentStore, OutfitStore $outfits): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $outfit = $outfits->visible($employee, $storeId)->find($outfitId);

        return $outfit === null ? [404, '方案不存在。'] : $outfits->update($outfit, $employee, $storeId, $request->validated());
    }

    /**
     * 保存搭配方案，首次保存时创建并关联服务记录。
     *
     * @param  int  $outfitId  要保存为门店正式方案的草稿编号。
     * @param  SaveOutfitRequest  $request  保存操作需要的确认参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, status: 'saved'}}
     */
    #[Post('outfits/{outfitId}/save', name: 'employee.outfit.save')]
    public function save(int $outfitId, SaveOutfitRequest $request, CurrentStore $currentStore, OutfitStore $outfits): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $outfit = $outfits->visible($employee, $storeId)->find($outfitId);

        return $outfit === null ? [404, '方案不存在。'] : $outfits->save($outfit, $employee, $request->validated());
    }
}
