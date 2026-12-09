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

#[RouteGroup('employee')]
#[Middleware('auth:sanctum')]
class SystemController extends Controller
{
    /**
     * 上传员工允许使用的文件，返回私有文件引用。
     *
     * @param  UploadFileRequest  $request  上传文件及文件用途。
     * @return array{0: int, 1: string}|array{0: int, 1: array{file_ref: string, mime_type: string, size: int}}
     */
    #[Post('system/files', name: 'employee.system.upload-file')]
    public function uploadFile(UploadFileRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验文件类型、大小和用途，保存到私有存储并返回文件引用。
        return $this->notImplemented();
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
        $param = $request->validated();

        // TODO: 根据 Sanctum 当前认证员工读取个人资料和当前门店信息。
        return $this->notImplemented();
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
        $param = $request->validated();

        // TODO: 校验可修改字段并更新当前员工个人资料。
        return $this->notImplemented();
    }
}
