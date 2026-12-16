<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Customer\UpdatePreferencesRequest;
use App\Http\Requests\Customer\UpdateProfileRequest;
use App\Http\Requests\Shared\UploadFileRequest;
use App\Models\Customer;
use App\Models\CustomerStylePreference;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\AiTaskEntitlement;
use App\Support\GarmentTaxonomy;
use App\Support\PublicImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

#[RouteGroup('customer')]
#[Middleware(['auth:sanctum', 'customer'])]
class SystemController extends Controller
{
    /**
     * 读取当前发布的衣物分类与标签选项。
     *
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    #[Get('system/taxonomy', name: 'customer.system.taxonomy')]
    public function taxonomy(GarmentTaxonomy $taxonomy): array
    {
        $published = $taxonomy->present();

        if ($published === null) {
            return [503, '衣物分类规则尚未发布，请稍后重试。'];
        }

        return [200, ['taxonomy' => $published]];
    }

    /**
     * 上传消费者允许使用的文件。
     *
     * @param  UploadFileRequest  $request  上传文件
     * @return array{0: int, 1: string}|array{0: int, 1: array{mimeType: string|null, size: int, lastModified: int, visibility: string, url: string}}
     */
    #[Post('system/upload', name: 'customer.system.upload-file')]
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
     * 查询当前消费者个人信息。
     *
     * @param  BasicRequest  $request  当前已认证请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{customer: array{id: int, name: string|null, nickname: string|null, gender: string|null, mobile: string|null}}}
     */
    #[Get('system/profile', name: 'customer.system.profile')]
    public function showProfile(BasicRequest $request): array
    {
        return [200, ['customer' => $request->user()->only(['id', 'name', 'nickname', 'gender', 'mobile'])]];
    }

    /**
     * @return array{0: int, 1: array{limit: int, used: int, remaining: int, resets_at: string}}
     */
    #[Get('system/daily-usage', name: 'customer.system.daily-usage')]
    public function dailyUsage(BasicRequest $request, AiTaskEntitlement $entitlement): array
    {
        return [200, $entitlement->customerUsage($request->user())];
    }

    /**
     * 设置当前消费者个人信息。
     *
     * @param  UpdateProfileRequest  $request  需要更新的姓名、昵称等允许修改的个人资料。
     * @return array{0: int, 1: string}|array{0: int, 1: array{customer: array{id: int, name: string|null, nickname: string|null, gender: string|null}}}
     */
    #[Patch('system/profile', name: 'customer.system.update-profile')]
    public function updateProfile(UpdateProfileRequest $request): array
    {
        $customer = $request->user();
        $customer->fill($request->validated());
        $customer->save();

        return [200, ['customer' => $customer->only(['id', 'name', 'nickname', 'gender'])]];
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

        foreach (['occasion_ids', 'styles', 'preferred_color_ids', 'avoided_color_ids', 'season_ids', 'size_preferences'] as $field) {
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
            'occasion_ids' => $preferences?->occasion_ids ?? [],
            'occasion_labels' => $preferences?->occasion_labels ?? [],
            'styles' => $preferences?->styles ?? [],
            'preferred_colors' => $preferences?->preferred_colors ?? [],
            'preferred_color_ids' => $preferences?->preferred_color_ids ?? [],
            'preferred_color_labels' => $preferences?->preferred_color_labels ?? [],
            'avoided_colors' => $preferences?->avoided_colors ?? [],
            'avoided_color_ids' => $preferences?->avoided_color_ids ?? [],
            'avoided_color_labels' => $preferences?->avoided_color_labels ?? [],
            'seasons' => $preferences?->seasons ?? [],
            'season_ids' => $preferences?->season_ids ?? [],
            'season_labels' => $preferences?->season_labels ?? [],
            'budget_max' => $preferences?->budget_max,
            'size_preferences' => $preferences?->size_preferences ?? [],
        ];
    }
}
