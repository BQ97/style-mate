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
use Illuminate\Support\Facades\Storage;

class VisualTaskIssuer
{
    private const MANNEQUIN_IMAGE_REF = 'man/dummy.png';

    private const MANNEQUIN_POSE_DESCRIPTION = '正面直立，双臂自然下垂，双脚分开，头部朝向正前方。';

    private const MANNEQUIN_FRAMING_DESCRIPTION = '全身取景，从头顶到脚部完整入镜，主体位于画面中央。';

    private const MANNEQUIN_BACKGROUND_DESCRIPTION = '白色或浅灰色无缝摄影棚背景。';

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

        if (! $this->outfits->isCompositionValid($outfit)) {
            return [422, '方案组合不符合要求，请重新选择衣物。'];
        }

        $snapshots = $outfit->items->pluck('item_snapshot')->all();
        $refs = array_map(fn (array $snapshot): ?string => $snapshot['image_ref'] ?? null, $snapshots);
        $attributes = array_map(fn (array $snapshot): array => $this->snapshotAttributes($snapshot), $snapshots);

        if ($refs === [] || in_array(null, $refs, true) || collect($refs)->contains(fn ($ref): bool => ! $this->images->exists($ref))) {
            return [422, '方案衣物原图不可用，请重新上传。'];
        }

        $fingerprint = $this->fingerprint($outfit);

        return $this->queue($actor, $storeId, 'outfit', [
            'operation' => 'mannequin_render',
            'outfit_id' => $outfit->id,
            'subject_image_ref' => self::MANNEQUIN_IMAGE_REF,
            'subject_description' => $this->mannequinDescription(),
            'image_mode' => 'composite',
            'template_version' => VisualImageGenerator::MANNEQUIN_PROMPT_TEMPLATE_VERSION,
            'inference_parameters' => $this->inferenceParameters($actor),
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
            $attributes = array_map(fn (array $snapshot): array => $this->snapshotAttributes($snapshot), $snapshots);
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
            $attributes = array_map(fn (int $id): array => $this->snapshotAttributes($garments[$id]->taxonomySnapshot(true)), $garmentIds);
        }

        if (
            $refs === [] || count($refs) > 4 || in_array(null, $refs, true)
            || collect($refs)->contains(fn ($ref): bool => ! $this->images->exists($ref))
        ) {
            return [422, '试穿衣物原图不可用，请重新上传。'];
        }

        $subjectAnalysis = [
            'pose' => $subject->pose,
            'framing' => $subject->framing,
            'background' => $subject->background,
            'current_clothing' => array_values($subject->current_clothing ?? []),
            'appearance_gender' => $subject->appearance_gender,
        ];

        return $this->queue($actor, $storeId, 'try_on', [
            'operation' => 'try_on',
            'subject_id' => $subject->id,
            'apply_as_default_subject' => filter_var(
                $input['apply_as_default_subject'] ?? false,
                FILTER_VALIDATE_BOOLEAN,
            ),
            'subject_image_ref' => $subject->image_ref,
            'subject_description' => $this->subjectDescription($subjectAnalysis),
            'subject_analysis' => $subjectAnalysis,
            'image_mode' => 'composite',
            'template_version' => VisualImageGenerator::PROMPT_TEMPLATE_VERSION,
            'inference_parameters' => $this->inferenceParameters($actor),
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
        $query = $this->owned($actor, $storeId, 'try_on')->with('outfit:id,title,status');

        if (isset($filters['outfit_id'])) {
            $query->where('outfit_id', (int) $filters['outfit_id']);
        }

        return $query->orderByDesc('id')->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (AiTask $task): array => $this->present($task));
    }

    /**
     * Paginate image generation and try-on results for an outfit, limited to tasks created by this actor.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function resultsForOutfit(Employee|Customer $actor, ?int $storeId, int $outfitId, array $filters): LengthAwarePaginator
    {
        $query = AiTask::query()
            ->where('store_id', $storeId)
            ->where('is_simulated', false)
            ->where('outfit_id', $outfitId)
            ->whereIn('task_type', ['outfit', 'try_on'])
            ->whereIn('input->operation', ['mannequin_render', 'try_on']);

        if ($actor instanceof Employee) {
            $query->where('created_by_employee_id', $actor->id);
        } else {
            $query->where('created_by_customer_id', $actor->id);
        }

        $results = $query->orderBy('id')->paginate(
            perPage: $filters['per_page'],
            page: $filters['current_page'] ?? 1,
        );
        $firstPosition = $results->firstItem() ?? 1;

        return $results->through(fn (AiTask $task, int $index): array => [
            'task_id' => $task->id,
            'operation' => $task->input['operation'],
            'status' => $task->status,
            'image_ref' => $task->status === 'succeeded' ? ($task->result['image_ref'] ?? null) : null,
            'position' => $firstPosition + $index,
            'created_at' => $task->created_at,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function present(AiTask $task): array
    {
        $subjectId = $task->task_type === 'try_on' && is_int($task->input['subject_id'] ?? null)
            ? $task->input['subject_id']
            : null;
        $bindingStatus = 'not_applicable';

        if ($task->created_by_customer_id !== null && $subjectId !== null) {
            $customer = Customer::query()->find($task->created_by_customer_id);
            $defaultSubjectId = $customer?->default_subject_id;
            $defaultSubjectId = $defaultSubjectId === null ? null : (int) $defaultSubjectId;
            $defaultSubjectAtSubmission = $task->input['default_subject_id_at_submission'] ?? null;

            if ($task->status !== 'succeeded') {
                $bindingStatus = 'none';
            } elseif ($defaultSubjectId === $subjectId) {
                $bindingStatus = 'bound';
            } elseif (
                is_int($defaultSubjectAtSubmission)
                && $defaultSubjectAtSubmission !== $subjectId
                && $defaultSubjectId === $defaultSubjectAtSubmission
            ) {
                $bindingStatus = ($task->input['binding_dismissed'] ?? false) === true
                    ? 'dismissed'
                    : 'replacement_pending';
            } else {
                $bindingStatus = ($task->input['binding_dismissed'] ?? false) === true
                    ? 'dismissed'
                    : 'none';
            }
        }

        return [
            'task_id' => $task->id,
            'status' => $task->status,
            'is_simulated' => false,
            'subject_id' => $subjectId,
            'binding_status' => $bindingStatus,
            'outfit_id' => $task->outfit_id,
            'outfit' => $task->outfit?->only(['id', 'title', 'status']),
            'result' => $task->status === 'succeeded' ? $task->result : null,
            'error_code' => $task->status === 'failed' ? $task->error_code : null,
            'error_message' => $task->status === 'failed' ? $task->error_message : null,
        ];
    }

    /**
     * @return array{0: int, 1: string|array{task_id: int, binding_status: string}}
     */
    public function dismissBinding(Customer $customer, int $taskId): array
    {
        $status = DB::transaction(function () use ($customer, $taskId): string {
            $lockedCustomer = Customer::query()->whereKey($customer->id)->lockForUpdate()->first();
            $task = AiTask::query()
                ->whereKey($taskId)
                ->where('created_by_customer_id', $customer->id)
                ->whereNull('created_by_employee_id')
                ->whereNull('store_id')
                ->where('task_type', 'try_on')
                ->lockForUpdate()
                ->first();

            if ($task === null || $task->status !== 'succeeded') {
                return 'not_found';
            }

            if (($task->input['binding_dismissed'] ?? false) === true) {
                return 'dismissed';
            }

            $subjectId = $task->input['subject_id'] ?? null;
            $defaultSubjectAtSubmission = $task->input['default_subject_id_at_submission'] ?? null;
            $customerDefaultSubjectId = $lockedCustomer?->default_subject_id;
            $customerDefaultSubjectId = $customerDefaultSubjectId === null ? null : (int) $customerDefaultSubjectId;

            if (
                ! is_int($subjectId)
                || ! is_int($defaultSubjectAtSubmission)
                || $defaultSubjectAtSubmission === $subjectId
                || $customerDefaultSubjectId !== $defaultSubjectAtSubmission
            ) {
                return 'not_pending';
            }

            $task->input = [...$task->input, 'binding_dismissed' => true];
            $task->save();

            return 'dismissed';
        });

        return match ($status) {
            'dismissed' => [200, ['task_id' => $taskId, 'binding_status' => 'dismissed']],
            'not_found' => [404, '试穿任务不存在。'],
            default => [409, '当前试穿任务没有待确认的换绑状态。'],
        };
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function delete(AiTask $task): array
    {
        $imageRef = $task->result['image_ref'] ?? null;
        DB::transaction(function () use ($task): void {
            $locked = AiTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            DB::table('ai_model_calls')->where('ai_task_id', $locked->id)->delete();
            DB::table('ai_task_attempts')->where('ai_task_id', $locked->id)->delete();
            $locked->delete();
        });

        $this->imageReferences->deleteIfUnreferenced(is_string($imageRef) ? $imageRef : null);
        Storage::disk('public')->deleteDirectory('ai-diagnostics/'.(int) $task->id);

        return [200, ['task_id' => $task->id, 'deleted' => true]];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function snapshotAttributes(array $snapshot): array
    {
        return Arr::only($snapshot, [
            'category', 'category_id', 'category_label',
            'subcategory', 'subcategory_id', 'subcategory_label',
            'color', 'color_id', 'color_label',
            'secondary_color', 'secondary_color_id', 'secondary_color_label',
            'pattern', 'pattern_id', 'pattern_label',
        ]);
    }

    public function fingerprint(Outfit $outfit): string
    {
        return hash('sha256', json_encode($outfit->items()->orderBy('position')->get()->map(fn ($item): array => [
            $item->garment_id,
            $item->position,
            $item->item_snapshot,
        ])->all(), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function inferenceParameters(Employee|Customer $actor): array
    {
        return [
            ...VisualImageGenerator::INFERENCE_PARAMETERS,
            'seed' => random_int(0, VisualGenerationInput::MAX_SEED),
            'user' => $this->endUserIdentifier($actor),
        ];
    }

    private function endUserIdentifier(Employee|Customer $actor): string
    {
        $type = $actor instanceof Employee ? 'employee' : 'customer';

        return 'sm_'.substr(hash('sha256', "style-mate:{$type}:{$actor->id}"), 0, 32);
    }

    /**
     * @param  array{pose: string|null, framing: string|null, background: string|null, current_clothing: array<int, string>}  $analysis
     */
    private function subjectDescription(array $analysis): string
    {
        $pose = $this->subjectDescriptionPart($analysis['pose']);
        $framing = $this->subjectDescriptionPart($analysis['framing']);
        $background = $this->subjectDescriptionPart($analysis['background']);

        return "真人；姿态：{$pose}；构图：{$framing}；背景：{$background}；原有服装全部替换为衣物参考，不得保留原服装。";
    }

    private function subjectDescriptionPart(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '未提供';
        }

        $normalized = trim($value);
        $normalized = preg_replace('/[；;。\s]+$/u', '', $normalized) ?? $normalized;

        return $normalized === '' ? '未提供' : $normalized;
    }

    private function mannequinDescription(): string
    {
        $details = [
            self::MANNEQUIN_POSE_DESCRIPTION,
            self::MANNEQUIN_FRAMING_DESCRIPTION,
            self::MANNEQUIN_BACKGROUND_DESCRIPTION,
            '原有服装全部替换为衣物参考，不得保留原服装。',
        ];

        return implode(' ', ['参考图中的假人。', ...$details]);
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

        [$task, $created, $creationError] = DB::transaction(function () use ($actor, $storeId, $type, $input, $outfitId, $taxonomyVersionId): array {
            $lockedActor = $actor->newQuery()->whereKey($actor->id)->lockForUpdate()->first();
            $query = $this->owned($actor, $storeId, $input['operation'])
                ->where('taxonomy_version_id', $taxonomyVersionId)
                ->whereIn('status', ['pending', 'processing']);
            $existing = $query->latest('id')->limit(20)->get()->first(
                fn (AiTask $task): bool => $this->deduplicationInput($task->input) === $this->deduplicationInput($input)
            );

            if ($existing !== null) {
                return [$existing, false, null];
            }

            if ($actor instanceof Employee && $input['operation'] === 'try_on') {
                $subjectId = $input['subject_id'] ?? null;
                $subject = is_int($subjectId)
                    ? Subject::query()->whereKey($subjectId)
                        ->where('created_by_employee_id', $actor->id)
                        ->where('store_id', $storeId)
                        ->whereNull('customer_id')
                        ->where('status', 'succeeded')
                        ->lockForUpdate()
                        ->first()
                    : null;

                if ($subject === null) {
                    return [null, false, [422, '人物主体无效、分析未成功或不属于当前身份，请重新上传。']];
                }

                $subjectWasUsed = AiTask::withTrashed()
                    ->where('created_by_employee_id', $actor->id)
                    ->where('store_id', $storeId)
                    ->where('task_type', 'try_on')
                    ->where('input->operation', 'try_on')
                    ->where('input->subject_id', $subject->id)
                    ->exists();

                if ($subjectWasUsed) {
                    return [null, false, [422, '员工试穿主体已使用，请上传本次照片后重试。']];
                }
            }

            if (($creationError = $this->entitlement->creationError($actor, $storeId, $input['operation'])) !== null) {
                return [null, false, $creationError];
            }

            if ($actor instanceof Customer && $input['operation'] === 'try_on') {
                $defaultSubjectId = $lockedActor?->default_subject_id;
                $input['default_subject_id_at_submission'] = $defaultSubjectId === null ? null : (int) $defaultSubjectId;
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

        if ($creationError !== null) {
            return $creationError;
        }

        if ($created) {
            ProcessVisualTask::dispatch($task->id);
        }

        return [200, ['task_id' => $task->id, 'status' => $task->status, 'is_simulated' => false]];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function deduplicationInput(array $input): array
    {
        unset($input['default_subject_id_at_submission'], $input['binding_dismissed']);

        if (is_array($input['inference_parameters'] ?? null)) {
            unset($input['inference_parameters']['seed']);
        }

        return $input;
    }
}
