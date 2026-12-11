<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Employee\UpdateProfileRequest;
use App\Http\Requests\Shared\DeletePrivateFileRequest;
use App\Http\Requests\Shared\PreviewFileRequest;
use App\Http\Requests\Shared\UploadFileRequest;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\CurrentStore;
use App\Support\OutfitStore;
use App\Support\PrivateImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[RouteGroup('employee')]
#[Middleware(['auth:sanctum', 'employee'])]
class SystemController extends Controller
{
    #[Delete('system/files', name: 'employee.system.delete-file')]
    public function deleteFile(DeletePrivateFileRequest $request, PrivateImageStore $images): array
    {
        return $images->deleteUpload($request->validated('file_ref'), $request->user());
    }

    #[Get('system/files/preview', name: 'employee.system.preview-file')]
    public function previewFile(PreviewFileRequest $request, PrivateImageStore $images, OutfitStore $outfits, CurrentStore $currentStore): array|BinaryFileResponse
    {
        $fileRef = $request->validated('file_ref');
        $employee = $request->user();

        if (! $images->canRead($fileRef, $employee, $currentStore->id($employee), $outfits)) {
            return [404, '图片不存在。'];
        }

        $response = response()->file(Storage::disk('local')->path($fileRef), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    /**
     * 上传员工允许使用的文件，返回私有文件引用。
     *
     * @param  UploadFileRequest  $request  上传文件及文件用途。
     * @return array{0: int, 1: string}|array{0: int, 1: array{file_ref: string, mime_type: string, size: int}}
     */
    #[Post('system/files', name: 'employee.system.upload-file')]
    public function uploadFile(UploadFileRequest $request, PrivateImageStore $images): array
    {
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            return [422, '请选择要上传的图片。'];
        }

        return [200, $images->store($file, 'employees', $request->user()->id, $request->validated('purpose'))];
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
