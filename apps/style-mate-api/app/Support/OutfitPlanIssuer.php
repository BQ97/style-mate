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

        $compositionCandidates = $garments->map(fn (Garment $garment): array => [
            'id' => $garment->id,
            'category' => $garment->category,
            'subcategory' => $garment->subcategory,
            'gender' => $garment->gender,
            'top_role' => $garment->top_role,
        ])->all();

        if (! OutfitComposition::hasFormableCombination($compositionCandidates, $planGender)) {
            return [422, '当前可选衣物无法组成合法搭配，请补充上衣、裤装、半身裙或女装连衣裙。'];
        }

        [$task, $created, $entitlementError] = DB::transaction(function () use ($actor, $storeId, $input, $garments, $taxonomyVersionId): array {
            $actor->newQuery()->whereKey($actor->id)->lockForUpdate()->first();
            $taskInput = [
                ...$input,
                ...$this->attributeCodes($input, $taxonomyVersionId),
                'operation' => 'plan',
                'taxonomy_version_id' => $taxonomyVersionId,
                'candidate_ids' => $garments->pluck('id')->all(),
            ];
            $tasks = AiTask::query()->where('task_type', 'outfit')
                ->where('store_id', $storeId)
                ->where('input->operation', 'plan')
                ->whereIn('status', ['pending', 'processing']);

            if ($actor instanceof Employee) {
                $tasks->where('created_by_employee_id', $actor->id);
            } else {
                $tasks->where('created_by_customer_id', $actor->id);
            }

            $existing = $tasks->latest('id')->limit(20)->get()->first(fn (AiTask $task): bool => $task->input === $taskInput);

            if ($existing !== null) {
                return [$existing, false, null];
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
     * 保留创建时的分类标签 code，并与请求中的选项 ID 一一对应。
     *
     * @param  array<string, mixed>  $input
     * @return array{occasion: string|null, seasons: list<string|null>, preferred_colors: list<string|null>, excluded_colors: list<string|null>}
     */
    private function attributeCodes(array $input, int $taxonomyVersionId): array
    {
        $options = $this->taxonomy->optionDetails($taxonomyVersionId);
        $codes = [];

        foreach ($options as $type => $items) {
            foreach ($items as $item) {
                $codes[$type][(int) $item['id']] = (string) $item['code'];
            }
        }

        $mapCodes = function (string $type, mixed $ids) use ($codes): array {
            if (! is_array($ids)) {
                return [];
            }

            return array_values(array_map(fn (mixed $id): ?string => is_numeric($id) ? ($codes[$type][(int) $id] ?? null) : null, $ids));
        };

        $occasionId = $input['occasion_id'] ?? null;

        return [
            'occasion' => is_numeric($occasionId) ? ($codes['occasion'][(int) $occasionId] ?? null) : null,
            'seasons' => $mapCodes('season', $input['season_ids'] ?? []),
            'preferred_colors' => $mapCodes('color', $input['preferred_color_ids'] ?? []),
            'excluded_colors' => $mapCodes('color', $input['excluded_color_ids'] ?? []),
        ];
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
        $query->whereIn('gender', [$planGender, 'unisex']);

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
            'result' => $task->status === 'succeeded' ? $task->result : null,
            'error_code' => $task->status === 'failed' ? $task->error_code : null,
            'error_message' => $task->status === 'failed' ? $task->error_message : null,
        ];
    }
}
