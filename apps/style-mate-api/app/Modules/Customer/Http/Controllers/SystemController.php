<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Customer\UpdatePreferencesRequest;
use App\Http\Requests\Customer\UpdateProfileRequest;
use App\Http\Requests\Shared\UploadFileRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('customer')]
#[Middleware('auth:sanctum')]
class SystemController extends Controller
{
    /**
     * 上传消费者允许使用的文件，返回私有文件引用。
     *
     * @param  UploadFileRequest  $request  上传文件及文件用途。
     * @return array{0: int, 1: string}|array{0: int, 1: array{file_ref: string, mime_type: string, size: int}}
     */
    #[Post('system/files', name: 'customer.system.upload-file')]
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
     * 查询当前消费者个人信息。
     *
     * @param  BasicRequest  $request  当前已认证请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{customer: array{id: int, name: string|null, nickname: string|null, mobile: string|null}}}
     */
    #[Get('system/profile', name: 'customer.system.profile')]
    public function showProfile(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 根据 Sanctum 当前认证消费者读取个人资料。
        return $this->notImplemented();
    }

    /**
     * 设置当前消费者个人信息。
     *
     * @param  UpdateProfileRequest  $request  需要更新的姓名、昵称等允许修改的个人资料。
     * @return array{0: int, 1: string}|array{0: int, 1: array{customer: array{id: int, name: string|null, nickname: string|null}}}
     */
    #[Patch('system/profile', name: 'customer.system.update-profile')]
    public function updateProfile(UpdateProfileRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验可修改字段并更新当前消费者个人资料。
        return $this->notImplemented();
    }

    /**
     * 查询当前消费者穿搭偏好。
     *
     * @param  BasicRequest  $request  当前已认证请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{preferences: array<string, mixed>}}
     */
    #[Get('system/preferences', name: 'customer.system.preferences')]
    public function showPreferences(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 查询当前消费者主动设置的可选穿搭偏好。
        return $this->notImplemented();
    }

    /**
     * 设置当前消费者穿搭偏好。
     *
     * @param  UpdatePreferencesRequest  $request  需要保存的偏好设置字段。
     * @return array{0: int, 1: string}|array{0: int, 1: array{preferences: array<string, mixed>}}
     */
    #[Patch('system/preferences', name: 'customer.system.update-preferences')]
    public function updatePreferences(UpdatePreferencesRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验并保存偏好，允许清空且不将偏好设为使用功能的前置条件。
        return $this->notImplemented();
    }
}
