<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSubscriptionPlanRequest;
use App\Http\Requests\Admin\SubscriptionPlanIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\SubscriptionPlan;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Support\Facades\DB;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class SubscriptionPlanController extends Controller
{
    private const AUDITED_FIELDS = [
        'code', 'name', 'description', 'duration_label', 'duration_days', 'benefits', 'display_price',
        'currency', 'sort_order', 'status', 'published_at',
    ];

    #[Get('subscription-plans', name: 'admin.subscription-plan.index')]
    public function index(SubscriptionPlanIndexRequest $request): array
    {
        $filters = $request->validated();
        $query = SubscriptionPlan::query();

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return [200, $query->orderBy('sort_order')->orderBy('id')
            ->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)];
    }

    #[Get('subscription-plans/{planId}', name: 'admin.subscription-plan.show')]
    public function show(int $planId, RouteParametersRequest $request): array
    {
        $plan = SubscriptionPlan::query()->find($planId);

        return $plan === null ? [404, '套餐不存在。'] : [200, $plan];
    }

    #[Post('subscription-plans', name: 'admin.subscription-plan.store')]
    public function store(SaveSubscriptionPlanRequest $request): array
    {
        $data = $request->validated();

        if (($data['status'] ?? 'draft') === 'published') {
            $data['published_at'] = now();
        }

        return DB::transaction(function () use ($data, $request): array {
            $plan = SubscriptionPlan::query()->create($data)->refresh();
            $this->recordAudit($request, 'subscription_plan.create', $plan, [], $plan->only(self::AUDITED_FIELDS));

            return [200, $plan];
        });
    }

    #[Patch('subscription-plans/{planId}', name: 'admin.subscription-plan.update')]
    public function update(int $planId, SaveSubscriptionPlanRequest $request): array
    {
        return DB::transaction(function () use ($planId, $request): array {
            $plan = SubscriptionPlan::query()->whereKey($planId)->lockForUpdate()->first();

            if ($plan === null) {
                return [404, '套餐不存在。'];
            }

            $data = $request->safe()->except(['planId']);

            if (($data['status'] ?? null) === 'published' && $plan->published_at === null) {
                $data['published_at'] = now();
            }

            $plan->fill($data);
            $changedFields = array_keys($plan->getDirty());

            if ($changedFields !== []) {
                $oldValues = [];

                foreach ($changedFields as $field) {
                    $oldValues[$field] = $plan->getOriginal($field);
                }

                $plan->save();
                $plan->refresh();
                $this->recordAudit($request, 'subscription_plan.update', $plan, $oldValues, $plan->only($changedFields));
            }

            return [200, $plan];
        });
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    private function recordAudit(SaveSubscriptionPlanRequest $request, string $action, SubscriptionPlan $plan, array $oldValues, array $newValues): void
    {
        DB::table('admin_audit_logs')->insert([
            'manager_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => 'subscription_plan',
            'subject_id' => (string) $plan->id,
            'old_values' => json_encode($oldValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'new_values' => json_encode($newValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
