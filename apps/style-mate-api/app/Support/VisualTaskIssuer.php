<?php

namespace App\Support;

use App\Jobs\ProcessVisualTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class VisualTaskIssuer
{
    public function __construct(
        public OutfitStore $outfits,
        public AiQueueGuard $queueGuard,
        public StoreProductAccess $storeProducts,
        public PublicImageStore $images,
        public ImageReferenceCleaner $imageReferences,
        public AiTaskEntitlement $entitlement,
    ) {}

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function render(Employee|Customer $actor, ?int $storeId, int $outfitId): array
    {
        if ($actor instanceof Customer && $storeId !== null) {
            return [403, '顾客任务不能使用门店上下文。'];
        }

        if (($error = $this->queueGuard->error(60, 'mannequin')) !== null) {
            return [503, $error];
        }

        $outfit = $this->outfits->visible($actor, $storeId)->find($outfitId);

        if ($outfit === null) {
            return [404, '方案不存在。'];
        }

        Gate::forUser($actor)->authorize('view', $outfit);

        if ($outfit->status !== 'saved') {
            return [422, '请先保存方案再生成假人展示图。'];
        }

        $snapshots = $outfit->items->pluck('item_snapshot')->all();
        $refs = array_map(fn (array $snapshot): ?string => $snapshot['image_ref'] ?? null, $snapshots);
        $attributes = array_map(fn (array $snapshot): array => Arr::only($snapshot, [
            'category', 'subcategory', 'color', 'secondary_color', 'pattern',
        ]), $snapshots);

        if ($refs === [] || in_array(null, $refs, true) || collect($refs)->contains(fn ($ref): bool => ! $this->images->exists($ref))) {
            return [422, '方案衣物原图不可用，请重新上传。'];
        }

        $fingerprint = $this->fingerprint($outfit);

        return $this->queue($actor, $storeId, 'outfit', [
            'operation' => 'mannequin_render',
            'outfit_id' => $outfit->id,
            'subject_image_ref' => 'man/dummy.png',
            'subject_description' => 'A mannequin in the supplied reference image.',
            'image_mode' => 'composite',
            'image_refs' => $refs,
            'garment_attributes' => $attributes,
            'fingerprint' => $fingerprint,
        ], $outfit->id, $outfit->taxonomy_version_id ?? $this->outfits->taxonomy->publishedVersionId());
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function tryOn(Employee|Customer $actor, ?int $storeId, array $input): array
    {
        if (($error = $this->queueGuard->error(60, 'try_on')) !== null) {
            return [503, $error];
        }

        $subjectQuery = Subject::query()->whereKey($input['subject_id'])
            ->where('status', 'succeeded');

        if ($actor instanceof Employee) {
            $subjectQuery->where('created_by_employee_id', $actor->id)
                ->where('store_id', $storeId)
                ->whereNull('customer_id');
        } else {
            $subjectQuery->where('customer_id', $actor->id)
                ->whereNull('store_id')
                ->whereNull('created_by_employee_id');
        }

        $subject = $subjectQuery->first();

        if ($subject === null) {
            return [422, '人物主体无效、分析未成功或不属于当前身份，请重新上传。'];
        }

        if (! $this->images->exists($subject->image_ref)) {
            return [422, '本人照片已失效，请重新上传。'];
        }

        $outfitId = $input['outfit_id'] ?? null;
        $taxonomyVersionId = $this->outfits->taxonomy->publishedVersionId();

        if ($outfitId !== null) {
            $outfit = $this->outfits->visible($actor, $storeId)->find($outfitId);

            if ($outfit === null) {
                return [404, '方案不存在。'];
            }

            Gate::forUser($actor)->authorize('view', $outfit);

            $snapshots = $outfit->items->pluck('item_snapshot')->all();
            $refs = array_map(fn (array $snapshot): ?string => $snapshot['image_ref'] ?? null, $snapshots);
            $attributes = array_map(fn (array $snapshot): array => Arr::only($snapshot, [
                'category', 'subcategory', 'color', 'secondary_color', 'pattern',
            ]), $snapshots);
            $taxonomyVersionId = $outfit->taxonomy_version_id ?? $taxonomyVersionId;
        } else {
            $garmentIds = $input['garment_ids'];
            $query = Garment::query()->whereKey($garmentIds);

            if ($actor instanceof Employee) {
                $query->where('store_id', $storeId);
            } else {
                $allowedStoreIds = $this->storeProducts->storeIds($actor);
                $query->where(function (Builder $query) use ($actor, $allowedStoreIds): void {
                    $query->where('customer_id', $actor->id)
                        ->orWhere(function (Builder $query) use ($allowedStoreIds): void {
                            $query->where('source', 'store_product')->where('sale_status', 'available')
                                ->whereIn('store_id', $allowedStoreIds);
                        });
                });
            }

            $garments = $query->get()->keyBy('id');

            if ($garments->count() !== count($garmentIds)) {
                return [422, '衣物不属于当前有权衣橱。'];
            }

            $refs = array_map(fn (int $id): ?string => $garments[$id]->image_ref, $garmentIds);
            $attributes = array_map(fn (int $id): array => $garments[$id]->only([
                'category', 'subcategory', 'color', 'secondary_color', 'pattern',
            ]), $garmentIds);
        }

        if (
            $refs === [] || count($refs) > 4 || in_array(null, $refs, true)
            || collect($refs)->contains(fn ($ref): bool => ! $this->images->exists($ref))
        ) {
            return [422, '试穿衣物原图不可用，请重新上传。'];
        }

        return $this->queue($actor, $storeId, 'try_on', [
            'operation' => 'try_on',
            'subject_id' => $subject->id,
            'subject_image_ref' => $subject->image_ref,
            'subject_description' => 'A person in the supplied reference image.',
            'image_mode' => 'composite',
            'image_refs' => $refs,
            'garment_attributes' => $attributes,
            'outfit_id' => $outfitId,
            'garment_ids' => $input['garment_ids'] ?? null,
        ], $outfitId, $taxonomyVersionId);
    }

    public function find(int $taskId, Employee|Customer $actor, ?int $storeId, string $operation): ?AiTask
    {
        $task = $this->owned($actor, $storeId, $operation)->with('outfit:id,title,status')->whereKey($taskId)->first();

        if ($task !== null) {
            Gate::forUser($actor)->authorize('view', $task);
        }

        return $task;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(Employee|Customer $actor, ?int $storeId, array $filters): LengthAwarePaginator
    {
        return $this->owned($actor, $storeId, 'try_on')->with('outfit:id,title,status')
            ->orderByDesc('id')->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (AiTask $task): array => $this->present($task));
    }

    /**
     * @return array<string, mixed>
     */
    public function present(AiTask $task): array
    {
        return [
            'task_id' => $task->id,
            'status' => $task->status,
            'is_simulated' => false,
            'outfit_id' => $task->outfit_id,
            'outfit' => $task->outfit?->only(['id', 'title', 'status']),
            'result' => $task->status === 'succeeded' ? $task->result : null,
            'error_code' => $task->status === 'failed' ? $task->error_code : null,
            'error_message' => $task->status === 'failed' ? $task->error_message : null,
        ];
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function delete(AiTask $task): array
    {
        $imageRef = $task->result['image_ref'] ?? null;
        DB::transaction(function () use ($task): void {
            $locked = AiTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            $locked->delete();
        });

        $this->imageReferences->deleteIfUnreferenced(is_string($imageRef) ? $imageRef : null);

        return [200, ['task_id' => $task->id, 'deleted' => true]];
    }

    public function fingerprint(Outfit $outfit): string
    {
        return hash('sha256', json_encode($outfit->items()->orderBy('position')->get()->map(fn ($item): array => [
            $item->garment_id,
            $item->position,
            $item->item_snapshot,
        ])->all(), JSON_THROW_ON_ERROR));
    }

    public function sourcesAvailable(AiTask $task, Employee|Customer $actor): bool
    {
        $refs = $task->input['image_refs'] ?? null;

        if (! is_array($refs) || $refs === []) {
            return false;
        }

        $outfitId = $task->input['outfit_id'] ?? null;

        if ($outfitId !== null) {
            $outfit = $this->outfits->visible($actor, $task->store_id)->find($outfitId);
            $snapshots = $outfit?->items->pluck('item_snapshot');

            return $snapshots?->pluck('image_ref')->all() === $refs;
        }

        $garmentIds = $task->input['garment_ids'] ?? null;

        if (! is_array($garmentIds) || $garmentIds === []) {
            return false;
        }

        if (count($garmentIds) > 4 || count(array_unique($garmentIds)) !== count($garmentIds)) {
            return false;
        }

        $query = Garment::query()->whereKey($garmentIds);

        if ($actor instanceof Employee) {
            $query->where('store_id', $task->store_id);
        } else {
            $allowedStoreIds = $this->storeProducts->storeIds($actor);
            $query->where(function (Builder $query) use ($actor, $allowedStoreIds): void {
                $query->where('customer_id', $actor->id)
                    ->orWhere(function (Builder $query) use ($allowedStoreIds): void {
                        $query->where('source', 'store_product')->where('sale_status', 'available')
                            ->whereIn('store_id', $allowedStoreIds);
                    });
            });
        }

        $available = $query->get(['id', 'image_ref'])->keyBy('id');

        return $available->count() === count($garmentIds)
            && array_map(fn (int $id): ?string => $available->get($id)?->image_ref, $garmentIds) === $refs;
    }

    /**
     * @return Builder<AiTask>
     */
    private function owned(Employee|Customer $actor, ?int $storeId, string $operation): Builder
    {
        $query = AiTask::query()->where('store_id', $storeId)->where('is_simulated', false)
            ->where('task_type', $operation === 'try_on' ? 'try_on' : 'outfit')
            ->where('input->operation', $operation);

        return $actor instanceof Employee
            ? $query->where('created_by_employee_id', $actor->id)
            : $query->where('created_by_customer_id', $actor->id);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function queue(Employee|Customer $actor, ?int $storeId, string $type, array $input, ?int $outfitId, ?int $taxonomyVersionId): array
    {
        if ($taxonomyVersionId === null) {
            return [503, '衣物分类规则尚未发布，请稍后重试。'];
        }

        [$task, $created, $entitlementError] = DB::transaction(function () use ($actor, $storeId, $type, $input, $outfitId, $taxonomyVersionId): array {
            $actor->newQuery()->whereKey($actor->id)->lockForUpdate()->first();
            $query = $this->owned($actor, $storeId, $input['operation'])
                ->where('taxonomy_version_id', $taxonomyVersionId)
                ->whereIn('status', ['pending', 'processing']);
            $existing = $query->latest('id')->limit(20)->get()->first(fn (AiTask $task): bool => $task->input === $input);

            if ($existing !== null) {
                return [$existing, false, null];
            }

            if (($entitlementError = $this->entitlement->creationError($actor, $storeId, $input['operation'])) !== null) {
                return [null, false, $entitlementError];
            }

            $task = AiTask::query()->create([
                'created_by_employee_id' => $actor instanceof Employee ? $actor->id : null,
                'created_by_customer_id' => $actor instanceof Customer ? $actor->id : null,
                'store_id' => $storeId,
                'outfit_id' => $outfitId,
                'taxonomy_version_id' => $taxonomyVersionId,
                'task_type' => $type,
                'operation' => $input['operation'],
                'status' => 'pending',
                'is_simulated' => false,
                'input' => $input,
            ]);

            return [$task, true, null];
        });

        if ($entitlementError !== null) {
            return $entitlementError;
        }

        if ($created) {
            ProcessVisualTask::dispatch($task->id);
        }

        return [200, ['task_id' => $task->id, 'status' => $task->status, 'is_simulated' => false]];
    }
}
