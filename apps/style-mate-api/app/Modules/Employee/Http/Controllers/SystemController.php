<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Employee\UpdateProfileRequest;
use App\Http\Requests\Shared\UploadFileRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\GarmentTaxonomy;
use App\Support\PublicImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

#[RouteGroup('employee')]
#[Middleware(['auth:sanctum', 'employee'])]
class SystemController extends Controller
{
    /**
     * 读取当前发布的衣物分类与标签选项。
     *
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    #[Get('system/taxonomy', name: 'employee.system.taxonomy')]
    public function taxonomy(GarmentTaxonomy $taxonomy): array
    {
        $published = $taxonomy->present();

        if ($published === null) {
            return [503, '衣物分类规则尚未发布，请稍后重试。'];
        }

        return [200, ['taxonomy' => $published]];
    }

    /**
     * 上传员工允许使用的文件。
     *
     * @param  UploadFileRequest  $request  上传文件
     * @return array{0: int, 1: string}|array{0: int, 1: array{mimeType: string|null, size: int, lastModified: int, visibility: string, url: string}}
     */
    #[Post('system/upload', name: 'employee.system.upload-file')]
    public function uploadFile(UploadFileRequest $request, PublicImageStore $images): array
    {
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            return [422, '请选择要上传的图片。'];
        }

        $path = $images->store($file, date('Ymd'), md5_file($file->getRealPath()).'.'.$file->getClientOriginalExtension());

        if (! is_string($path)) {
            return [500, '图片保存失败。'];
        }

        return [200, [
            'mimeType' => $file->getMimeType(),
            'size' => Storage::disk('public')->size($path),
            'lastModified' => Storage::disk('public')->lastModified($path),
            'visibility' => Storage::disk('public')->getVisibility($path),
            'url' => $path,
        ]];
    }

    /**
     * 查询当前员工个人信息。
     *
     * @param  BasicRequest  $request  当前已认证请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{employee: array{id: int, name: string|null, nickname: string|null, mobile: string|null}, store: array{id: int, name: string}|null}}
     */
    #[Get('system/profile', name: 'employee.system.profile')]
    public function showProfile(BasicRequest $request): array
    {
        $employee = $request->user();

        $membership = $employee->memberships()
            ->where('status', 'active')
            ->whereHas('store', fn ($query) => $query->where('status', 'active'))
            ->with('store:id,name')
            ->first();

        return [200, [
            'employee' => $employee->only(['id', 'name', 'nickname', 'mobile']),
            'store' => $membership?->store?->only(['id', 'name']),
        ]];
    }

    /**
     * 设置当前员工个人信息。
     *
     * @param  UpdateProfileRequest  $request  需要更新的姓名、昵称等允许修改的个人资料。
     * @return array{0: int, 1: string}|array{0: int, 1: array{employee: array{id: int, name: string|null, nickname: string|null}}}
     */
    #[Patch('system/profile', name: 'employee.system.update-profile')]
    public function updateProfile(UpdateProfileRequest $request): array
    {
        $employee = $request->user();

        $employee->fill($request->validated());
        $employee->save();

        return [200, [
            'employee' => $employee->only(['id', 'name', 'nickname']),
        ]];
    }
}
