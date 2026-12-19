<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\ServiceRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OutfitStore
{
    public function __construct(
        public StoreProductAccess $storeProducts,
        public ImageReferenceCleaner $imageReferences,
        public GarmentTaxonomy $taxonomy,
    ) {}

    /**
     * @return Builder<Outfit>
     */
    public function visible(Employee|Customer $actor, ?int $storeId): Builder
    {
        $query = Outfit::query();

        if ($actor instanceof Customer) {
            return $query->where('customer_id', $actor->id);
        }

        if ($storeId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('store_id', $storeId)->where('created_by_employee_id', $actor->id);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function create(Employee|Customer $actor, ?int $storeId, array $input): array
    {
        $taxonomyVersionId = $this->taxonomy->publishedVersionId();
        $items = $taxonomyVersionId === null ? null : $this->validatedItems($actor, $storeId, $input['items']);
        $planGender = $input['plan_gender'] ?? null;
        $conditions = array_key_exists('conditions', $input)
            ? $this->taxonomy->withConditionCodes($input['conditions'], $taxonomyVersionId)
            : null;

        if ($items === null) {
            return [422, '方案单品必须属于当前有权衣橱，且编号和位置不能重复。'];
        }

        if (! $this->compositionIsValid(array_map(fn (array $item): array => $item['item_snapshot'], $items), $planGender, $actor instanceof Employee)) {
            return [422, '方案组合不符合要求，请按男装或女装方案规则选择衣物。'];
        }

        $outfit = DB::transaction(function () use ($actor, $storeId, $input, $items, $taxonomyVersionId, $planGender, $conditions): Outfit {
            $outfit = Outfit::query()->create([
                ...Arr::only($input, ['title', 'description', 'plan_gender']),
                ...($conditions === null ? [] : ['conditions' => $conditions]),
                'store_id' => $storeId,
                'customer_id' => $actor instanceof Customer ? $actor->id : null,
                'created_by_employee_id' => $actor instanceof Employee ? $actor->id : null,
                'created_by_customer_id' => $actor instanceof Customer ? $actor->id : null,
                'taxonomy_version_id' => $taxonomyVersionId,
                'plan_gender' => $planGender,
                'summary' => $this->summaryFromItems($items),
                'origin' => 'custom',
                'status' => 'draft',
            ]);
            $outfit->items()->createMany($items);

            return $outfit;
        });

        return [200, $this->present($outfit)];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function update(Outfit $outfit, Employee|Customer $actor, ?int $storeId, array $input): array
    {
        Gate::forUser($actor)->authorize('update', $outfit);

        $items = null;
        $taxonomyVersionId = $outfit->taxonomy_version_id;
        $planGender = array_key_exists('plan_gender', $input) ? $input['plan_gender'] : $outfit->plan_gender;
        $conditions = null;

        if (isset($input['items'])) {
            $taxonomyVersionId = $this->taxonomy->publishedVersionId();
            $items = $taxonomyVersionId === null ? null : $this->validatedItems($actor, $storeId, $input['items']);

            if ($items === null) {
                return [422, '方案单品必须属于当前有权衣橱，且编号和位置不能重复。'];
            }
        }

        if (array_key_exists('conditions', $input)) {
            $conditions = $this->taxonomy->withConditionCodes($input['conditions'], $taxonomyVersionId);
        }

        if ($items !== null || array_key_exists('plan_gender', $input)) {
            $snapshots = $items === null
                ? $outfit->items()->orderBy('position')->get()->pluck('item_snapshot')->all()
                : array_map(fn (array $item): array => $item['item_snapshot'], $items);

            if (! $this->compositionIsValid($snapshots, $planGender, $actor instanceof Employee)) {
                return [422, '方案组合不符合要求，请按男装或女装方案规则选择衣物。'];
            }
        }

        $staleMannequinRef = null;

        DB::transaction(function () use ($outfit, $input, $items, $taxonomyVersionId, $planGender, $conditions, &$staleMannequinRef): void {
            $outfit->fill(Arr::only($input, ['title', 'description', 'plan_gender']));

            if ($conditions !== null) {
                $outfit->conditions = $conditions;
            }

            $outfit->plan_gender = $planGender;

            if ($items !== null) {
                $outfit->taxonomy_version_id = $taxonomyVersionId;
                $existing = $outfit->items()->orderBy('position')->get();
                $previous = $existing->map(fn ($item): array => [$item->garment_id, $item->position])->all();
                $current = collect($items)->map(fn (array $item): array => [
                    $item['garment_id'],
                    $item['position'],
                ])->all();
                $compositionChanged = $previous !== $current;
                $existingByGarment = $existing->keyBy('garment_id');

                foreach ($items as &$item) {
                    $previousSnapshot = $existingByGarment->get($item['garment_id'])?->item_snapshot;
                    if ($previousSnapshot !== null) {
                        if (! $compositionChanged) {
                            $item['item_snapshot']['title'] = $previousSnapshot['title'] ?? null;
                        }
                        if (array_key_exists('reason', $previousSnapshot)) {
                            $item['item_snapshot']['reason'] = $previousSnapshot['reason'];
                        }
                    }
                }
                unset($item);

                $snapshotChanged = $existing->pluck('item_snapshot')->all() !== array_column($items, 'item_snapshot');

                if ($compositionChanged || $snapshotChanged) {
                    $staleMannequinRef = $outfit->mannequin_image_ref;
                    $outfit->mannequin_image_ref = null;
                    if ($compositionChanged && $outfit->origin === 'custom') {
                        $outfit->summary = $this->summaryFromItems($items);
                    }
                    $outfit->items()->delete();
                    $outfit->items()->createMany($items);
                }
            }

            $outfit->save();
        });

        $this->imageReferences->deleteIfUnreferenced($staleMannequinRef);

        return [200, $this->present($outfit->refresh())];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function save(Outfit $outfit, Employee $employee, array $input): array
    {
        Gate::forUser($employee)->authorize('save', $outfit);

        if (! $this->isCompositionValid($outfit)) {
            return [422, '方案组合不符合要求，请重新选择衣物。'];
        }

        DB::transaction(function () use ($outfit, $employee, $input): void {
            $locked = Outfit::query()->whereKey($outfit->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'saved') {
                return;
            }

            $service = ServiceRecord::query()->create([
                'store_id' => $locked->store_id,
                'created_by_employee_id' => $employee->id,
                ...Arr::only($input, ['customer_name', 'customer_phone', 'needs']),
            ]);
            $locked->service_id = $service->id;
            $locked->status = 'saved';
            $locked->save();
        });

        return [200, [
            'outfit_id' => $outfit->id,
            'summary' => $outfit->summary ?? '',
            'status' => 'saved',
        ]];
    }

    /**
     * @return array{0: int, 1: array{outfit_id: int, status: string}}
     */
    public function saveCustomer(Outfit $outfit): array
    {
        if (! $this->isCompositionValid($outfit)) {
            return [422, '方案组合不符合要求，请重新选择衣物。'];
        }

        DB::transaction(function () use ($outfit): void {
            $locked = Outfit::query()->whereKey($outfit->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'saved') {
                $locked->update(['status' => 'saved']);
            }
        });

        return [200, [
            'outfit_id' => $outfit->id,
            'summary' => $outfit->summary ?? '',
            'status' => 'saved',
        ]];
    }

    /**
     * Persist a completed plan and its garment snapshots.
     *
     * @param  list<array{garment_id: int, position: int, reason: string}>  $items
     */
    public function createGenerated(
        Employee|Customer $actor,
        ?int $storeId,
        array $items,
        string $summary,
        string $description,
        string $planGender,
        int $taxonomyVersionId,
        array $conditions,
        bool $hasSelectedGarments = false,
    ): Outfit {
        $validatedItems = $this->validatedItems($actor, $storeId, array_map(
            fn (array $item): array => Arr::only($item, ['garment_id', 'position']),
            $items,
        ));

        if ($validatedItems === null) {
            throw new \RuntimeException('Generated outfit garments are no longer available to this account.');
        }

        $reasons = collect($items)->keyBy('garment_id');

        foreach ($validatedItems as &$item) {
            $item['item_snapshot']['reason'] = $reasons->get($item['garment_id'])['reason'];
        }
        unset($item);

        $outfit = Outfit::query()->create([
            'store_id' => $storeId,
            'customer_id' => $actor instanceof Customer ? $actor->id : null,
            'created_by_employee_id' => $actor instanceof Employee ? $actor->id : null,
            'created_by_customer_id' => $actor instanceof Customer ? $actor->id : null,
            'taxonomy_version_id' => $taxonomyVersionId,
            'status' => $actor instanceof Customer ? 'saved' : 'draft',
            'title' => mb_substr($summary, 0, 200),
            'summary' => $summary,
            'origin' => $hasSelectedGarments ? 'ai_selected' : 'ai_wardrobe',
            'conditions' => $conditions,
            'plan_gender' => $planGender,
            'description' => $description,
        ]);
        $outfit->items()->createMany($validatedItems);

        return $outfit;
    }

    /**
     * Ensure a customer's saved outfit is favorited.
     *
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function favoriteCustomer(Outfit $outfit): array
    {
        return $this->setCustomerFavorite($outfit, true);
    }

    /**
     * Ensure a customer's saved outfit is not favorited.
     *
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function unfavoriteCustomer(Outfit $outfit): array
    {
        return $this->setCustomerFavorite($outfit, false);
    }

    /**
     * @param  Builder<Outfit>  $query
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(Builder $query, array $filters): LengthAwarePaginator
    {
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (array_key_exists('favorited', $filters)) {
            $filters['favorited']
                ? $query->whereNotNull('favorited_at')
                : $query->whereNull('favorited_at');
        }

        return $query->with('items')->orderByDesc('id')
            ->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (Outfit $outfit): array => $this->present($outfit)['outfit']);
    }

    /**
     * @return array{outfit: array<string, mixed>, items: list<array<string, mixed>>}
     */
    public function present(Outfit $outfit): array
    {
        $outfit->loadMissing('items');

        return [
            'outfit' => [
                ...$outfit->only([
                    'id',
                    'store_id',
                    'customer_id',
                    'status',
                    'title',
                    'summary',
                    'origin',
                    'description',
                    'conditions',
                    'plan_gender',
                    'service_id',
                    'mannequin_image_ref',
                    'favorited_at',
                    'created_at',
                    'updated_at',
                ]),
                'summary' => $outfit->summary ?? '',
                'favorited' => $outfit->favorited_at !== null,
            ],
            'items' => $outfit->items->map(fn ($item): array => $item->only(['garment_id', 'position', 'item_snapshot']))->all(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>|null
     */
    private function validatedItems(Employee|Customer $actor, ?int $storeId, array $items): ?array
    {
        $ids = array_column($items, 'garment_id');
        $positions = array_column($items, 'position');

        if (
            in_array(null, $ids, true) || count(array_unique($ids)) !== count($items)
            || count(array_unique($positions)) !== count($items)
        ) {
            return null;
        }

        $query = Garment::query()->whereKey($ids);
        $query->whereNotNull('image_ref');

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

        if ($garments->count() !== count($items)) {
            return null;
        }

        foreach ($garments as $garment) {
            if ($garment->taxonomy_version_id !== null
                && ! $this->taxonomy->acceptsGarmentAttributes($garment->taxonomySnapshot(), $garment->taxonomy_version_id)) {
                return null;
            }
        }

        usort($items, fn (array $left, array $right): int => $left['position'] <=> $right['position']);

        return array_map(function (array $item) use ($garments): array {
            $garment = $garments[$item['garment_id']];

            return [
                'garment_id' => $garment->id,
                'position' => (int) $item['position'],
                'item_snapshot' => [
                    'id' => $garment->id,
                    'title' => $garment->title,
                    'image_ref' => $garment->image_ref,
                    ...$garment->taxonomySnapshot(true),
                    'gender' => $garment->gender,
                    'top_role' => $garment->top_role,
                    'source' => $garment->source,
                    'size' => $garment->size,
                    'brand' => $garment->brand,
                    'price' => $garment->price,
                    'sale_status' => $garment->sale_status,
                ],
            ];
        }, $items);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function summaryFromItems(array $items): string
    {
        $titles = array_filter(
            array_map(fn (array $item): ?string => $item['item_snapshot']['title'], $items),
            fn (?string $title): bool => $title !== null && $title !== '',
        );

        return mb_substr(implode('、', $titles), 0, 240);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function compositionIsValid(array $items, ?string $planGender, bool $allowUnsetAttributes = false): bool
    {
        return OutfitComposition::isValid($items, $planGender, $allowUnsetAttributes);
    }

    public function isCompositionValid(Outfit $outfit): bool
    {
        $snapshots = $outfit->items()->orderBy('position')->get()->pluck('item_snapshot')->all();

        return OutfitComposition::isValid($snapshots, $outfit->plan_gender, $outfit->created_by_employee_id !== null);
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    private function setCustomerFavorite(Outfit $outfit, bool $favorited): array
    {
        if ($outfit->status !== 'saved') {
            return [422, '草稿方案不可收藏。'];
        }

        $draft = false;

        DB::transaction(function () use ($outfit, $favorited, &$draft): void {
            $locked = Outfit::query()->whereKey($outfit->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'saved') {
                $draft = true;

                return;
            }

            $locked->favorited_at = $favorited
                ? ($locked->favorited_at ?? now())
                : null;
            $locked->save();
        });

        if ($draft) {
            return [422, '草稿方案不可收藏。'];
        }

        return [200, $this->favoriteData($outfit->refresh())];
    }

    /**
     * @return array{outfit_id: int, favorited: bool, favorited_at: Carbon|null}
     */
    private function favoriteData(Outfit $outfit): array
    {
        return [
            'favorited' => $outfit->favorited_at !== null,
            'outfit_id' => $outfit->id,
            'favorited_at' => $outfit->favorited_at,
        ];
    }
}
