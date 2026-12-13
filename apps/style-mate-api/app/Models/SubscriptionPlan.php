<?php

namespace App\Models;

use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id 订阅套餐目录项唯一标识
 * @property string $code 套餐稳定编码
 * @property string $name 套餐展示名称
 * @property string|null $description 套餐展示说明
 * @property string $duration_label 展示期限说明，不用于订阅计费
 * @property array<array-key, mixed> $benefits 套餐展示权益说明，不用于权限判定
 * @property numeric $display_price 展示价格，不触发支付
 * @property string $currency 展示价格币种
 * @property int $sort_order 展示排序
 * @property string $status 目录发布状态
 * @property Carbon|null $published_at 首次发布时间
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $duration_days 购买后生效天数；旧目录项补齐前不可购买
 *
 * @method static \Database\Factories\SubscriptionPlanFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereBenefits($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereCurrency($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereDisplayPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereDurationDays($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereDurationLabel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan wherePublishedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereSortOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SubscriptionPlan whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['code', 'name', 'description', 'duration_label', 'duration_days', 'benefits', 'display_price', 'currency', 'sort_order', 'status', 'published_at'])]
class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'benefits' => 'array',
            'duration_days' => 'integer',
            'display_price' => 'decimal:2',
            'sort_order' => 'integer',
            'published_at' => 'datetime',
        ];
    }
}
