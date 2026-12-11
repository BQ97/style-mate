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
use App\Support\PrivateImageStore;
use Illuminate\Http\UploadedFile;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class SystemController extends Controller
{
    /**
     * 上传消费者允许使用的文件，返回私有文件引用。
     *
     * @param  UploadFileRequest  $request  上传文件及文件用途。
     * @return array{0: int, 1: string}|array{0: int, 1: array{file_ref: string, mime_type: string, size: int}}
     */
    #[Post('system/files', name: 'admin.system.upload-file')]
    public function uploadFile(UploadFileRequest $request, PrivateImageStore $images): array
    {
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            return [422, '请选择要上传的图片。'];
        }

        return [200, $images->store($file, 'managers', $request->user()->id, $request->validated('purpose'))];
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

    /**
     * 查询当前管理员穿搭偏好。
     *
     * @param  BasicRequest  $request  当前已认证请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{preferences: array<string, mixed>}}
     */
    #[Get('system/preferences', name: 'admin.system.preferences')]
    public function showPreferences(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 查询当前管理员主动设置的可选穿搭偏好。
        return $this->notImplemented();
    }

    /**
     * 设置当前管理员穿搭偏好。
     *
     * @param  UpdatePreferencesRequest  $request  需要保存的偏好设置字段。
     * @return array{0: int, 1: string}|array{0: int, 1: array{preferences: array<string, mixed>}}
     */
    #[Patch('system/preferences', name: 'admin.system.update-preferences')]
    public function updatePreferences(UpdatePreferencesRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验并保存偏好，允许清空且不将偏好设为使用功能的前置条件，针对当前管理员。
        return $this->notImplemented();
    }
}
