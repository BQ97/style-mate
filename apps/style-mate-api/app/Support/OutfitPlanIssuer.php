<?php

namespace App\Support;

use App\Jobs\ProcessOutfitPlanTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OutfitPlanIssuer
{
    public function __construct(
        public AiQueueGuard $queueGuard,
        public StoreProductAccess $storeProducts,
        public GarmentTaxonomy $taxonomy,
        public AiTaskEntitlement $entitlement,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: int, 1: string|array{task_id: int, status: string, is_simulated: false}}
     */
    public function issue(Employee|Customer $actor, ?int $storeId, array $input): array
    {
        if (($error = $this->queueGuard->error(60, 'text')) !== null) {
            return [503, $error];
        }

        $taxonomyVersionId = $this->taxonomy->publishedVersionId();

        if ($taxonomyVersionId === null) {
            return [503, '衣物分类规则尚未发布，请稍后重试。'];
        }

        $planGender = $input['plan_gender'] ?? null;

        if (! in_array($planGender, OutfitComposition::PLAN_GENDERS, true)) {
            return [422, '请选择男装或女装方案。'];
        }

        $garments = $this->candidates($actor, $storeId, $input);

        if ($garments->isEmpty() || (isset($input['garment_ids']) && $garments->count() !== count($input['garment_ids']))) {
            return [422, '没有符合条件且有权使用的衣物。'];
        }

        $anchorId = $input['anchor_garment_id'] ?? null;
        if ($anchorId !== null && ! $garments->contains('id', $anchorId)) {
            return [422, '指定单品不在有权使用的候选衣物中。'];
        }

        $compositionCandidates = $garments->map(fn (Garment $garment): array => [
            'id' => $garment->id,
            'category' => $garment->category,
            'subcategory' => $garment->subcategory,
            'gender' => $garment->gender,
            'top_role' => $garment->top_role,
        ])->all();

        $formable = $anchorId === null
            ? OutfitComposition::hasFormableCombination($compositionCandidates, $planGender, $actor instanceof Employee)
            : OutfitComposition::hasFormableCombinationWithAnchor($compositionCandidates, $anchorId, $planGender, $actor instanceof Employee);

        if (! $formable) {
            return [422, '当前可选衣物无法组成合法搭配，请补充上衣、裤装、半身裙或女装连衣裙。'];
        }

        [$task, $created, $entitlementError] = DB::transaction(function () use ($actor, $storeId, $input, $garments, $taxonomyVersionId): array {
            $actor->newQuery()->whereKey($actor->id)->lockForUpdate()->first();
            $idempotencyKey = $input['idempotency_key'] ?? null;
            unset($input['idempotency_key']);
            $taskInput = [
                ...$input,
                ...$this->taxonomy->conditionCodes($input, $taxonomyVersionId),
                'operation' => 'plan',
                'taxonomy_version_id' => $taxonomyVersionId,
                'candidate_ids' => $garments->pluck('id')->all(),
            ];
            $requestFingerprint = hash('sha256', json_encode($taskInput, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $taskInput['request_fingerprint'] = $requestFingerprint;

            $tasks = AiTask::query()->where('task_type', 'outfit')
                ->where('store_id', $storeId)
                ->where('input->operation', 'plan');

            if ($actor instanceof Employee) {
                $tasks->where('created_by_employee_id', $actor->id);
            } else {
                $tasks->where('created_by_customer_id', $actor->id);
            }

            if ($idempotencyKey !== null) {
                $tasks->where('input->idempotency_key', $idempotencyKey);
            } else {
                $tasks->whereIn('status', ['pending', 'processing'])
                    ->where('input->request_fingerprint', $requestFingerprint);
            }

            $existing = $tasks->latest('id')->first();

            if ($existing !== null) {
                if ($idempotencyKey !== null && ($existing->input['request_fingerprint'] ?? null) !== $requestFingerprint) {
                    return [null, false, [409, '相同幂等编号已用于不同的穿搭条件。']];
                }

                return [$existing, false, null];
            }

            if ($idempotencyKey !== null) {
                $taskInput['idempotency_key'] = $idempotencyKey;
            }

            if (($entitlementError = $this->entitlement->creationError($actor, $storeId, 'plan')) !== null) {
                return [null, false, $entitlementError];
            }

            $task = AiTask::query()->create([
                'created_by_employee_id' => $actor instanceof Employee ? $actor->id : null,
                'created_by_customer_id' => $actor instanceof Customer ? $actor->id : null,
                'store_id' => $storeId,
                'taxonomy_version_id' => $taxonomyVersionId,
                'task_type' => 'outfit',
                'operation' => 'plan',
                'status' => 'pending',
                'is_simulated' => false,
                'input' => $taskInput,
            ]);

            return [$task, true, null];
        });

        if ($entitlementError !== null) {
            return $entitlementError;
        }

        if ($created) {
            ProcessOutfitPlanTask::dispatch($task->id);
        }

        return [200, ['task_id' => $task->id, 'status' => $task->status, 'is_simulated' => false]];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Collection<int, Garment>
     */
    public function candidates(Employee|Customer $actor, ?int $storeId, array $input): Collection
    {
        $planGender = $input['plan_gender'] ?? null;

        if (! in_array($planGender, OutfitComposition::PLAN_GENDERS, true)) {
            return new Collection;
        }

        $query = Garment::query();
        $source = $input['source'] ?? 'personal_wardrobe';
        $preferences = $actor instanceof Customer ? $actor->stylePreference : null;
        $excludedColorIds = $input['excluded_color_ids'] ?? $preferences?->avoided_color_ids ?? [];
        $budgetMax = $input['budget_max'] ?? $preferences?->budget_max;

        if ($actor instanceof Employee) {
            $query->where('store_id', $storeId);

            if ($source === 'store_products') {
                $query->where('source', 'store_product');
            }
        } else {
            $allowedStoreIds = $this->storeProducts->storeIds($actor);
            $query->where(function (Builder $query) use ($actor, $source, $allowedStoreIds): void {
                if ($source === 'personal_wardrobe' || $source === 'mixed') {
                    $query->where('customer_id', $actor->id);
                }

                if ($source === 'store_products' || $source === 'mixed') {
                    $method = $source === 'store_products' ? 'where' : 'orWhere';
                    $query->{$method}(function (Builder $query) use ($allowedStoreIds): void {
                        $query->where('source', 'store_product')->where('sale_status', 'available')
                            ->whereIn('store_id', $allowedStoreIds);
                    });
                }
            });
        }

        $query->where(function (Builder $query): void {
            $query->where('source', '!=', 'store_product')->orWhere('sale_status', 'available');
        });
        $query->whereNotNull('image_ref');

        if ($actor instanceof Employee) {
            $query->where(function (Builder $query) use ($planGender): void {
                $query->whereIn('gender', [$planGender, 'unisex'])
                    ->orWhereNull('gender')
                    ->orWhere('gender', '');
            });
        } else {
            $query->whereIn('gender', [$planGender, 'unisex']);
        }

        if (isset($input['garment_ids'])) {
            $query->whereIn('id', $input['garment_ids']);
        }

        if ($excludedColorIds !== []) {
            $query->where(function (Builder $query) use ($excludedColorIds): void {
                $query->whereNull('color_id')->orWhereNotIn('color_id', $excludedColorIds);
            });
        }

        if ($budgetMax !== null) {
            $query->where(function (Builder $query) use ($budgetMax): void {
                $query->whereNull('price')->orWhere('price', '<=', $budgetMax);
            });
        }

        return $query->orderBy('id')->get()
            ->filter(fn (Garment $garment): bool => $garment->taxonomy_version_id === null
                || $this->taxonomy->acceptsGarmentAttributes($garment->taxonomySnapshot(), $garment->taxonomy_version_id))
            ->values();
    }

    public function find(int $taskId, Employee|Customer $actor, ?int $storeId): ?AiTask
    {
        $tasks = AiTask::query()->whereKey($taskId)->where('task_type', 'outfit')
            ->where('input->operation', 'plan')->where('is_simulated', false)->where('store_id', $storeId);

        if ($actor instanceof Employee) {
            $tasks->where('created_by_employee_id', $actor->id);
        } else {
            $tasks->where('created_by_customer_id', $actor->id);
        }

        $task = $tasks->first();

        if ($task !== null) {
            Gate::forUser($actor)->authorize('view', $task);
        }

        return $task;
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
            'plan_gender' => $task->input['plan_gender'] ?? null,
            'outfit_id' => $task->result['outfit_id'] ?? null,
            'summary' => $task->result['summary'] ?? '',
            'result' => $task->status === 'succeeded' ? $task->result : null,
            'error_code' => $task->status === 'failed' ? $task->error_code : null,
            'error_message' => $task->status === 'failed' ? $task->error_message : null,
        ];
    }
}
