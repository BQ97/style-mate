<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class CustomerPhoneUpdater
{
    /**
     * Apply an authorized phone change while enforcing the account's annual limit.
     *
     * @return array{0: int, 1: string|array{customer: array{id: int, mobile: string}, changes_remaining: int}}
     */
    public function update(Customer $customer, string $mobile): array
    {
        try {
            return DB::transaction(function () use ($customer, $mobile): array {
                $lockedCustomer = Customer::query()
                    ->whereKey($customer->id)
                    ->lockForUpdate()
                    ->first();

                if ($lockedCustomer === null) {
                    return [404, '顾客账号不存在。'];
                }

                if ($lockedCustomer->status !== 'active') {
                    return [403, '顾客权限不足。'];
                }

                if (Customer::query()->where('mobile', $mobile)->where('id', '!=', $lockedCustomer->id)->exists()) {
                    return [409, '该手机号已绑定其他账号。'];
                }

                $windowStart = now()->subYear();
                $successfulChanges = DB::table('customer_phone_changes')
                    ->where('customer_id', $lockedCustomer->id)
                    ->where('changed_at', '>', $windowStart)
                    ->count();

                if ($lockedCustomer->mobile === $mobile) {
                    return [200, [
                        'customer' => [
                            'id' => $lockedCustomer->id,
                            'mobile' => $this->maskMobile($mobile),
                        ],
                        'changes_remaining' => max(0, 3 - $successfulChanges),
                    ]];
                }

                if ($successfulChanges >= 3) {
                    return [429, '一年内手机号变更次数已达上限。'];
                }

                $lockedCustomer->mobile = $mobile;
                $lockedCustomer->save();

                DB::table('customer_phone_changes')->insert([
                    'customer_id' => $lockedCustomer->id,
                    'changed_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return [200, [
                    'customer' => [
                        'id' => $lockedCustomer->id,
                        'mobile' => $this->maskMobile($mobile),
                    ],
                    'changes_remaining' => max(0, 2 - $successfulChanges),
                ]];
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                return [409, '该手机号已绑定其他账号。'];
            }

            throw $exception;
        }
    }

    private function maskMobile(string $mobile): string
    {
        $suffixLength = min(4, strlen($mobile) - 4);
        $middleLength = strlen($mobile) - 3 - $suffixLength;

        return substr($mobile, 0, 3)
            . str_repeat('*', $middleLength)
            . substr($mobile, -$suffixLength);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $errorInfo = $exception->errorInfo ?? [];
        $sqlState = (string) ($errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($errorInfo[1] ?? 0);

        return $sqlState === '23505'
            || $driverCode === 1062
            || ($sqlState === '23000' && str_contains($exception->getMessage(), 'UNIQUE constraint failed'));
    }
}
