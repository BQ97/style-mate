<?php

namespace App\Support;

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class PrivateImageStore
{
    public function __construct(public StoreProductAccess $storeProducts) {}

    /**
     * @return array{file_ref: string, mime_type: string, size: int}
     */
    public function store(UploadedFile $file, string $ownerType, int $ownerId, string $purpose): array
    {
        $directory = "{$ownerType}/{$ownerId}/{$purpose}";
        $path = $file->storeAs($directory, Str::uuid().'.'.$file->extension(), 'local');

        if ($path === false) {
            throw new RuntimeException('无法保存私有图片。');
        }

        return [
            'file_ref' => $path,
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
        ];
    }

    public function belongsTo(string $fileRef, string $ownerType, int $ownerId, string $purpose): bool
    {
        $prefix = "{$ownerType}/{$ownerId}/{$purpose}/";

        return preg_match('~^'.preg_quote($prefix, '~').'[0-9a-f-]{36}\.(jpg|jpeg|png|webp)$~', $fileRef) === 1
            && Storage::disk('local')->exists($fileRef);
    }

    public function canRead(string $fileRef, Employee|Customer $actor, ?int $storeId, OutfitStore $outfits): bool
    {
        if (! preg_match('~^(?:employees|customers)/[1-9][0-9]*/(?:avatar|garment|try_on)/[0-9a-f-]{36}\.(?:jpg|jpeg|png|webp)$|^generated/(?:mannequin|try_on)/[1-9][0-9]*/[0-9a-f-]{36}\.(?:jpg|jpeg|png|webp)$~', $fileRef)
            || ! Storage::disk('local')->exists($fileRef)) {
            return false;
        }

        $ownerType = $actor instanceof Employee ? 'employees' : 'customers';

        foreach (['avatar', 'try_on'] as $purpose) {
            if ($this->belongsTo($fileRef, $ownerType, $actor->id, $purpose)) {
                return true;
            }
        }

        if ($this->belongsTo($fileRef, $ownerType, $actor->id, 'garment')
            && ! Garment::withTrashed()->where('image_ref', $fileRef)->exists()) {
            return true;
        }

        if (str_starts_with($fileRef, 'generated/try_on/')) {
            return $this->ownedResults($actor, $storeId, 'try_on')->where('result->image_ref', $fileRef)->exists();
        }

        if (str_starts_with($fileRef, 'generated/mannequin/')) {
            return $outfits->visible($actor, $storeId)->where('mannequin_image_ref', $fileRef)->exists();
        }

        $garments = Garment::query()->where('image_ref', $fileRef);

        if ($actor instanceof Employee) {
            if ($storeId === null) {
                return false;
            }

            $garments->where('store_id', $storeId);
        } else {
            $allowedStoreIds = $this->storeProducts->storeIds($actor);
            $garments->where(function (Builder $query) use ($actor, $allowedStoreIds): void {
                $query->where('customer_id', $actor->id)
                    ->orWhere(function (Builder $query) use ($allowedStoreIds): void {
                        $query->where('source', 'store_product')->where('sale_status', 'available')
                            ->whereIn('store_id', $allowedStoreIds);
                    });
            });
        }

        if ($garments->exists()) {
            return true;
        }

        return $outfits->visible($actor, $storeId)
            ->whereHas('items', fn (Builder $query): Builder => $query->where('item_snapshot->image_ref', $fileRef))
            ->exists();
    }

    /**
     * @return array{0: int, 1: string|array{file_ref: string, deleted: bool}}
     */
    public function deleteUpload(string $fileRef, Employee|Customer $actor): array
    {
        $ownerType = $actor instanceof Employee ? 'employees' : 'customers';

        if (! collect(['avatar', 'garment', 'try_on'])->contains(
            fn (string $purpose): bool => $this->belongsTo($fileRef, $ownerType, $actor->id, $purpose),
        )) {
            return [404, '图片不存在。'];
        }

        $inUse = Garment::query()->where('image_ref', $fileRef)->exists()
            || Outfit::query()->whereHas('items', fn (Builder $query): Builder => $query->where('item_snapshot->image_ref', $fileRef))->exists()
            || AiTask::query()->whereIn('status', ['pending', 'processing'])
                ->where(function (Builder $query) use ($fileRef): void {
                    $query->where('input->image_ref', $fileRef)
                        ->orWhere('input->person_image_ref', $fileRef)
                        ->orWhereJsonContains('input->image_refs', $fileRef);
                })->exists();

        if ($inUse) {
            return [409, '图片仍被衣物、方案或运行中任务使用。'];
        }

        Storage::disk('local')->delete($fileRef);

        return [200, ['file_ref' => $fileRef, 'deleted' => true]];
    }

    /**
     * @return Builder<AiTask>
     */
    private function ownedResults(Employee|Customer $actor, ?int $storeId, string $operation): Builder
    {
        $query = AiTask::query()->where('store_id', $storeId)->where('status', 'succeeded')
            ->where('task_type', $operation)->where('input->operation', $operation);

        return $actor instanceof Employee
            ? $query->where('created_by_employee_id', $actor->id)
            : $query->where('created_by_customer_id', $actor->id);
    }
}
