<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Customer\UpdateProfileRequest;
use App\Http\Requests\Shared\UploadFileRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\PublicImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class SystemController extends Controller
{
    /**
     * 上传管理员允许使用的文件。
     *
     * @param  UploadFileRequest  $request  上传文件
     * @return array{0: int, 1: string}|array{0: int, 1: array{mimeType: string|null, size: int, lastModified: int, visibility: string, url: string}}
     */
    #[Post('system/upload', name: 'admin.system.upload-file')]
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
     * 查询当前管理员个人信息。
     *
     * @param  BasicRequest  $request  当前已认证请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{admin: array{id: int, name: string|null, nickname: string|null, mobile: string|null}}}
     */
    #[Get('system/profile', name: 'admin.system.profile')]
    public function showProfile(BasicRequest $request): array
    {
        return [200, ['admin' => $request->user()->only(['id', 'name', 'nickname', 'mobile'])]];
    }

    /**
     * 设置当前管理员个人信息。
     *
     * @param  UpdateProfileRequest  $request  需要更新的姓名、昵称等允许修改的个人资料。
     * @return array{0: int, 1: string}|array{0: int, 1: array{admin: array{id: int, name: string|null, nickname: string|null}}}
     */
    #[Patch('system/profile', name: 'admin.system.update-profile')]
    public function updateProfile(UpdateProfileRequest $request): array
    {
        $manager = $request->user();
        $manager->fill($request->validated());
        $manager->save();

        return [200, ['admin' => $manager->only(['id', 'name', 'nickname'])]];
    }
}
