<?php

namespace App\Support;

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\StoreSubscription;
use Illuminate\Support\Carbon;

class AiTaskEntitlement
{
    public const CUSTOMER_DAILY_LIMIT = 10;

    private const BUSINESS_TIMEZONE = 'Asia/Shanghai';

    /**
     * Call after locking the actor row and checking for an existing in-flight task.
     *
     * @return array{0: int, 1: string}|null
     */
    public function creationError(Employee|Customer $actor, ?int $storeId, string $operation): ?array
    {
        if ($actor instanceof Employee) {
            if (! in_array($operation, ['plan', 'mannequin_render', 'try_on'], true)) {
                return null;
            }

            return $storeId !== null && StoreSubscription::query()
                ->where('store_id', $storeId)
                ->where('expires_at', '>', now())
                ->exists()
                ? null : [403, '当前门店订阅未生效或已到期。'];
        }

        if (! in_array($operation, ['plan', 'try_on'], true)) {
            return null;
        }

        return $this->customerUsage($actor)['remaining'] > 0
            ? null : [429, '今日免费次数已用完，请明天再试。'];
    }

    /**
     * @return array{limit: int, used: int, remaining: int, resets_at: string}
     */
    public function customerUsage(Customer $customer): array
    {
        $dayStart = Carbon::now(self::BUSINESS_TIMEZONE)->startOfDay();
        $dayEnd = $dayStart->copy()->addDay();
        $used = AiTask::query()->withTrashed()
            ->where('created_by_customer_id', $customer->id)
            ->whereIn('operation', ['plan', 'try_on'])
            ->whereIn('status', ['pending', 'processing', 'succeeded'])
            ->where('created_at', '>=', $dayStart->copy()->utc())
            ->where('created_at', '<', $dayEnd->copy()->utc())
            ->count();

        return [
            'limit' => self::CUSTOMER_DAILY_LIMIT,
            'used' => $used,
            'remaining' => max(0, self::CUSTOMER_DAILY_LIMIT - $used),
            'resets_at' => $dayEnd->utc()->toISOString(),
        ];
    }
}
