<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\OutfitGenerationRequest;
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

#[RouteGroup('employee')]
#[Middleware('auth:sanctum')]
class OutfitController extends Controller
{
    /**
     * 创建搭配方案生成任务。
     *
     * @param  OutfitGenerationRequest  $request  搭配来源、衣物、场合和风格条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}
     */
    #[Post('outfit-generations', name: 'employee.outfit.generate')]
    public function generate(OutfitGenerationRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验场景、偏好及候选衣物归属，异步生成实际衣物编号组成的方案。
        return $this->notImplemented();
    }

    /**
     * 查询搭配生成任务状态和结果。
     *
     * @param  int  $taskId  要查询的搭配生成任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('outfit-generations/{taskId}', name: 'employee.outfit.generation')]
    public function showGeneration(int $taskId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验任务创建者后返回状态和经过衣物归属校验的方案。
        return $this->notImplemented();
    }

    /**
     * 基于已选方案创建假人穿搭展示图任务。
     *
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string}}
     */
    #[Post('outfits/{outfitId}/mannequin-renders', name: 'employee.outfit.render')]
    public function render(int $outfitId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验方案归属及衣物图片，异步生成假人展示图并关联方案。
        return $this->notImplemented();
    }

    /**
     * 查询本人发起的假人穿搭展示图任务。
     *
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('outfit-renders/{taskId}', name: 'employee.outfit.render-status')]
    public function showRender(int $taskId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 限制任务创建者、门店及 input.operation=mannequin_render。
        return $this->notImplemented();
    }

    /**
     * 查询当前员工可访问的搭配方案。
     *
     * @param  PaginatedRequest  $request  分页查询参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('outfits', name: 'employee.outfit.index')]
    public function index(PaginatedRequest $request): array
    {
        $param = $request->validated();

        // TODO: 按当前门店和员工权限分页查询搭配方案。
        return $this->notImplemented();
    }

    /**
     * 创建当前员工的搭配草稿。
     *
     * @param  OutfitStoreRequest  $request  待保存的搭配标题、说明、条件和衣物快照。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>}}
     */
    #[Post('outfits', name: 'employee.outfit.store')]
    public function store(OutfitStoreRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验单品归属和方案字段，创建草稿但不创建服务记录。
        return $this->notImplemented();
    }

    /**
     * 查询搭配方案详情。
     *
     * @param  int  $outfitId  要查询的搭配方案编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>, items: list<array<string, mixed>>}}
     */
    #[Get('outfits/{outfitId}', name: 'employee.outfit.show')]
    public function show(int $outfitId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验方案归属及门店权限后返回方案和单品快照。
        return $this->notImplemented();
    }

    /**
     * 修改尚未保存的搭配草稿。
     *
     * @param  int  $outfitId  要修改的搭配方案编号。
     * @param  OutfitUpdateRequest  $request  需要更新的标题、说明或条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>}}
     */
    #[Patch('outfits/{outfitId}', name: 'employee.outfit.update')]
    public function update(int $outfitId, OutfitUpdateRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验方案仍为草稿、单品归属和当前员工权限后更新。
        return $this->notImplemented();
    }

    /**
     * 保存搭配方案，首次保存时创建并关联服务记录。
     *
     * @param  int  $outfitId  要保存为门店正式方案的草稿编号。
     * @param  SaveOutfitRequest  $request  保存操作需要的确认参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, status: 'saved'}}
     */
    #[Post('outfits/{outfitId}/save', name: 'employee.outfit.save')]
    public function save(int $outfitId, SaveOutfitRequest $request): array
    {
        $param = $request->validated();

        // TODO: 幂等地保存方案，并在事务中首次创建服务记录和关联关系。
        return $this->notImplemented();
    }
}
