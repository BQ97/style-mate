<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\OutfitFeedbackRequest;
use App\Http\Requests\Customer\OutfitGenerationRequest;
use App\Http\Requests\Customer\OutfitIndexRequest;
use App\Http\Requests\Customer\OutfitUpdateRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('customer')]
#[Middleware('auth:sanctum')]
class OutfitController extends Controller
{
    /**
     * 创建个人搭配方案生成任务。
     *
     * @param  OutfitGenerationRequest  $request  个人衣物、场合和风格条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}
     */
    #[Post('outfit-generations', name: 'customer.outfit.generate')]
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
    #[Get('outfit-generations/{taskId}', name: 'customer.outfit.generation')]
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
    #[Post('outfits/{outfitId}/mannequin-renders', name: 'customer.outfit.render')]
    public function render(int $outfitId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验本人方案及衣物图片，异步生成假人展示图并关联方案。
        return $this->notImplemented();
    }

    /**
     * 查询本人发起的假人穿搭展示图任务。
     *
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('outfit-renders/{taskId}', name: 'customer.outfit.render-status')]
    public function showRender(int $taskId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 限制任务创建者及 input.operation=mannequin_render。
        return $this->notImplemented();
    }

    /**
     * 查询当前消费者保存的搭配方案。
     *
     * @param  OutfitIndexRequest  $request  分页、状态和收藏筛选参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('outfits', name: 'customer.outfit.index')]
    public function index(OutfitIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 仅分页查询当前消费者拥有的方案。
        return $this->notImplemented();
    }

    /**
     * 查询个人搭配方案详情。
     *
     * @param  int  $outfitId  要查询的个人搭配方案编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>, items: list<array<string, mixed>>}}
     */
    #[Get('outfits/{outfitId}', name: 'customer.outfit.show')]
    public function show(int $outfitId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验方案属于当前消费者后返回方案和单品快照。
        return $this->notImplemented();
    }

    /**
     * 修改当前消费者个人搭配方案。
     *
     * @param  int  $outfitId  要修改的个人搭配方案编号。
     * @param  OutfitUpdateRequest  $request  需要更新的标题、说明或条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>}}
     */
    #[Patch('outfits/{outfitId}', name: 'customer.outfit.update')]
    public function update(int $outfitId, OutfitUpdateRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验方案归属和可修改状态后更新消费者个人副本。
        return $this->notImplemented();
    }

    /**
     * 删除当前消费者个人搭配方案。
     *
     * @param  int  $outfitId  要删除的个人搭配方案编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, deleted: bool}}
     */
    #[Delete('outfits/{outfitId}', name: 'customer.outfit.destroy')]
    public function destroy(int $outfitId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验方案归属并按规则删除个人方案。
        return $this->notImplemented();
    }

    /**
     * 收藏个人搭配方案。
     *
     * @param  int  $outfitId  要收藏的个人搭配方案编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, favorited: bool}}
     */
    #[Post('outfits/{outfitId}/favorites', name: 'customer.outfit.favorite')]
    public function favorite(int $outfitId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验方案归属并幂等记录收藏状态。
        return $this->notImplemented();
    }

    /**
     * 提交个人搭配反馈。
     *
     * @param  int  $outfitId  提交反馈的搭配方案编号。
     * @param  OutfitFeedbackRequest  $request  反馈内容和反馈类型。
     * @return array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, feedback: string}}
     */
    #[Post('outfits/{outfitId}/feedback', name: 'customer.outfit.feedback')]
    public function feedback(int $outfitId, OutfitFeedbackRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验反馈类型和方案归属，记录可后续修改或清除的反馈。
        return $this->notImplemented();
    }
}
