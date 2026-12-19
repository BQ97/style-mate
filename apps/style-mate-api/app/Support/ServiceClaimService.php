<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Outfit;
use App\Models\ServiceClaim;
use App\Models\ServiceClaimLink;
use App\Models\ServiceRecord;
use App\Models\Store;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ServiceClaimService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(int $storeId, int $creatorEmployeeId, array $filters): LengthAwarePaginator
    {
        $query = ServiceRecord::query()
            ->where('store_id', $storeId)
            ->where('created_by_employee_id', $creatorEmployeeId)
            ->withCount('outfits');

        if (isset($filters['created_from'])) {
            $query->whereDate('created_at', '>=', $filters['created_from']);
        }

        if (isset($filters['created_to'])) {
            $query->whereDate('created_at', '<=', $filters['created_to']);
        }

        return $query->orderByDesc('id')->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (ServiceRecord $service): array => [
                ...$service->only(['id', 'store_id', 'created_by_employee_id', 'customer_name', 'needs', 'created_at']),
                'outfits_count' => $service->outfits_count,
            ]);

    }

    /**
     * @return array<string, mixed>
     */
    public function detail(ServiceRecord $service): array
    {
        $service->load(['outfits.items', 'claimLinks', 'claim']);

        return [
            'service' => [
                ...$service->only(['id', 'store_id', 'created_by_employee_id', 'customer_name', 'customer_phone', 'needs', 'created_at']),
                'outfits' => $service->outfits->map(fn (Outfit $outfit): array => [
                    ...$outfit->only(['id', 'status', 'title', 'description', 'mannequin_image_ref']),
                    'items' => $outfit->items->map(fn ($item): array => $item->only(['garment_id', 'position', 'item_snapshot']))->all(),
                ])->all(),
                'claimed' => $service->claim !== null,
            ],
            'claim_links' => $service->claimLinks->map(fn (ServiceClaimLink $link): array => $link->only([
                'id', 'expires_at', 'revoked_at', 'created_at',
            ]))->all(),
        ];
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function createLink(ServiceRecord $service, Employee $employee, string $expiresAt): array
    {
        return DB::transaction(function () use ($service, $employee, $expiresAt): array {
            $locked = ServiceRecord::query()->whereKey($service->id)->lockForUpdate()->firstOrFail();

            if ($locked->claim()->exists() || ! $locked->outfits()->where('status', 'saved')->exists()) {
                return [409, '服务已领取或没有已保存方案。'];
            }

            $locked->claimLinks()->whereNull('revoked_at')->where('expires_at', '>', now())
                ->update(['revoked_at' => now()]);
            $token = bin2hex(random_bytes(32));
            $link = $locked->claimLinks()->create([
                'created_by_employee_id' => $employee->id, 'token_hash' => hash('sha256', $token),
                'expires_at' => $expiresAt,
            ]);

            return [200, [
                'link_id' => $link->id, 'token' => $token,
                'expires_at' => $link->expires_at->toISOString(),
                'url' => route('customer.claim.preview', ['token' => $token]),
            ]];
        });
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function revoke(ServiceRecord $service, int $linkId): array
    {
        return DB::transaction(function () use ($service, $linkId): array {
            $locked = ServiceRecord::query()->whereKey($service->id)->lockForUpdate()->firstOrFail();
            $link = $locked->claimLinks()->whereKey($linkId)->lockForUpdate()->first();

            if ($link === null) {
                return [404, '领取入口不存在。'];
            }

            if ($locked->claim()->exists() || $link->revoked_at !== null || $link->expires_at->isPast()) {
                return [409, '领取入口已失效或服务已领取。'];
            }

            $link->update(['revoked_at' => now()]);

            return [200, ['link_id' => $link->id, 'revoked' => true]];
        });
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function preview(string $token): array
    {
        $link = ServiceClaimLink::query()->where('token_hash', hash('sha256', $token))
            ->with('service.store')->first();

        if ($link === null || $link->revoked_at !== null || $link->expires_at->isPast()
            || $link->service->store?->status !== 'active'
            || $link->service->claim()->exists()) {
            return [404, '领取入口不存在或已失效。'];
        }

        return [200, [
            'service_id' => $link->service_id, 'store_name' => $link->service->store->name,
            'expires_at' => $link->expires_at->toISOString(), 'available' => true,
        ]];
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function claim(string $token, Customer $customer): array
    {
        return DB::transaction(function () use ($token, $customer): array {
            $link = ServiceClaimLink::query()->where('token_hash', hash('sha256', $token))->first();

            if ($link === null) {
                return [404, '领取入口不存在或已失效。'];
            }

            $service = ServiceRecord::query()->whereKey($link->service_id)->lockForUpdate()->firstOrFail();
            $store = Store::query()->whereKey($service->store_id)->lockForUpdate()->first();

            if ($store === null || $store->status !== 'active') {
                return [404, '领取入口不存在或已失效。'];
            }

            $previous = $service->claim()->first();

            if ($previous !== null) {
                if ($previous->customer_id === $customer->id && $previous->claim_link_id === $link->id) {
                    return [200, $this->claimResult($previous)];
                }

                return [409, '该服务已被领取。'];
            }

            $link->refresh();

            if ($link->revoked_at !== null || $link->expires_at->isPast()) {
                return [404, '领取入口不存在或已失效。'];
            }

            $source = $service->outfits()->where('status', 'saved')->with('items')->first();

            if ($source === null) {
                return [409, '服务没有可领取的已保存方案。'];
            }

            $claim = ServiceClaim::query()->create([
                'service_id' => $service->id, 'claim_link_id' => $link->id,
                'customer_id' => $customer->id,
            ]);
            $copy = Outfit::query()->create([
                'store_id' => $source->store_id, 'customer_id' => $customer->id,
                'created_by_customer_id' => $customer->id, 'service_id' => $service->id,
                'claim_id' => $claim->id, 'status' => 'saved',
                'title' => $source->title, 'description' => $source->description,
                'conditions' => $source->conditions, 'mannequin_image_ref' => $source->mannequin_image_ref,
            ]);
            $copy->items()->createMany($source->items->map(fn ($item): array => $item->only([
                'garment_id', 'position', 'item_snapshot',
            ]))->all());

            return [200, $this->claimResult($claim, $copy)];
        });
    }

    /**
     * @return array{claim_id: int, service_id: int, outfit_id: int, claimed_at: string}
     */
    private function claimResult(ServiceClaim $claim, ?Outfit $copy = null): array
    {
        $outfit = $copy ?? $claim->outfits()->firstOrFail();

        return [
            'claim_id' => $claim->id, 'service_id' => $claim->service_id,
            'outfit_id' => $outfit->id, 'claimed_at' => $claim->created_at->toISOString(),
        ];
    }
}
