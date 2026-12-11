<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Customer\UpdatePreferencesRequest;
use App\Http\Requests\Customer\UpdateProfileRequest;
use App\Http\Requests\Shared\DeletePrivateFileRequest;
use App\Http\Requests\Shared\PreviewFileRequest;
use App\Http\Requests\Shared\UploadFileRequest;
use App\Models\Customer;
use App\Models\CustomerStylePreference;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\OutfitStore;
use App\Support\PrivateImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[RouteGroup('customer')]
#[Middleware(['auth:sanctum', 'customer'])]
class SystemController extends Controller
{
    #[Delete('system/files', name: 'customer.system.delete-file')]
    public function deleteFile(DeletePrivateFileRequest $request, PrivateImageStore $images): array
    {
        return $images->deleteUpload($request->validated('file_ref'), $request->user());
    }

    #[Get('system/files/preview', name: 'customer.system.preview-file')]
    public function previewFile(PreviewFileRequest $request, PrivateImageStore $images, OutfitStore $outfits): array|BinaryFileResponse
    {
        $fileRef = $request->validated('file_ref');

        if (! $images->canRead($fileRef, $request->user(), null, $outfits)) {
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
     * 上传消费者允许使用的文件，返回私有文件引用。
     *
     * @param  UploadFileRequest  $request  上传文件及文件用途。
     * @return array{0: int, 1: string}|array{0: int, 1: array{file_ref: string, mime_type: string, size: int}}
     */
    #[Post('system/files', name: 'customer.system.upload-file')]
    public function uploadFile(UploadFileRequest $request, PrivateImageStore $images): array
    {
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            return [422, '请选择要上传的图片。'];
        }

        return [200, $images->store($file, 'customers', $request->user()->id, $request->validated('purpose'))];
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
        return [200, ['customer' => $request->user()->only(['id', 'name', 'nickname', 'mobile'])]];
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
        $customer = $request->user();
        $customer->fill($request->validated());
        $customer->save();

        return [200, ['customer' => $customer->only(['id', 'name', 'nickname'])]];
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
        $customer = $request->user();

        if (! $customer instanceof Customer || $customer->status !== 'active') {
            return [403, '顾客权限不足。'];
        }

        return [200, ['preferences' => $this->preferenceData($customer->stylePreference)]];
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
        $customer = $request->user();

        if (! $customer instanceof Customer || $customer->status !== 'active') {
            return [403, '顾客权限不足。'];
        }

        $attributes = $request->validated();

        foreach (['occasions', 'styles', 'preferred_colors', 'avoided_colors', 'seasons', 'size_preferences'] as $field) {
            if (array_key_exists($field, $attributes) && $attributes[$field] === null) {
                $attributes[$field] = [];
            }
        }

        $preferences = $customer->stylePreference()->firstOrCreate([]);
        $preferences->fill($attributes);
        $preferences->save();

        return [200, ['preferences' => $this->preferenceData($preferences->refresh())]];
    }

    /**
     * @return array<string, mixed>
     */
    private function preferenceData(?CustomerStylePreference $preferences): array
    {
        return [
            'occasions' => $preferences?->occasions ?? [],
            'styles' => $preferences?->styles ?? [],
            'preferred_colors' => $preferences?->preferred_colors ?? [],
            'avoided_colors' => $preferences?->avoided_colors ?? [],
            'seasons' => $preferences?->seasons ?? [],
            'budget_max' => $preferences?->budget_max,
            'size_preferences' => $preferences?->size_preferences ?? [],
        ];
    }
}
