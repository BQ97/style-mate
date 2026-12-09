<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Employee\UpdateProfileRequest;
use App\Http\Requests\Shared\UploadFileRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Http\UploadedFile;

#[RouteGroup('employee')]
#[Middleware('auth:sanctum')]
class SystemController extends Controller
{
    /**
     * 上传员工允许使用的文件，返回私有文件引用。
     *
     * @param  UploadFileRequest  $request  上传文件及文件用途。
     * @return array{0: int, 1: string}|array{0: int, 1: array{url: string, mimeType: string, size: int, lastModified: int, visibility: string}}
     */
    #[Post('system/files', name: 'employee.system.upload-file')]
    public function uploadFile(UploadFileRequest $request): array
    {
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            return [422, '请选择要上传的图片。'];
        }

        if (!$file->isValid()) {
            return [501, '文件上传失败'];
        }

        $fileExtension = $file->extension();

        if (!in_array($fileExtension, ['jpg', 'jpeg', 'png'])) {
            return [501, '只能上传jpg,jpeg,png格式的文件'];
        }

        if ($file->getSize() >= 10240000) {
            return [501, '大小不能超过10M'];
        }

        $path = $file->storeAs(date('Ymd'), md5_file($file->getRealPath()) . '.' . $fileExtension);

        return [200, [
            'mimeType' => $file->getMimeType(),
            'size' => Storage::size($path),
            'lastModified' => Storage::lastModified($path),
            'visibility' => Storage::getVisibility($path),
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
