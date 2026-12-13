<?php

namespace App\Models;

use Database\Factories\AiTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id AI 任务唯一标识
 * @property int|null $created_by_employee_id 发起任务的员工账号 ID
 * @property int|null $created_by_customer_id 发起任务的消费者账号 ID
 * @property int|null $store_id 任务所属门店 ID；消费者任务为空
 * @property string $task_type 任务类型
 * @property string $status 任务处理状态
 * @property bool $is_simulated 是否为模拟任务结果
 * @property array<array-key, mixed> $input 任务输入参数
 * @property array<array-key, mixed>|null $result 任务结果数据
 * @property string|null $error_message 任务失败原因
 * @property Carbon|null $deleted_at 软删除时间
 * @property Carbon|null $created_at 任务创建时间
 * @property Carbon|null $updated_at 任务最后更新时间
 * @property int|null $outfit_id
 * @property string|null $error_code
 * @property string|null $operation 任务细分操作
 * @property int|null $taxonomy_version_id
 * @property-read Customer|null $createdByCustomer
 * @property-read Employee|null $createdByEmployee
 * @property-read Outfit|null $outfit
 * @property-read Store|null $store
 *
 * @method static \Database\Factories\AiTaskFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereCreatedByCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereCreatedByEmployeeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereErrorCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereErrorMessage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereInput($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereIsSimulated($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereOperation($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereOutfitId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereResult($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereStoreId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereTaskType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereTaxonomyVersionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiTask withoutTrashed()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'created_by_employee_id',
    'created_by_customer_id',
    'store_id',
    'outfit_id',
    'taxonomy_version_id',
    'task_type',
    'operation',
    'status',
    'is_simulated',
    'input',
    'result',
    'error_message',
    'error_code',
])]
class AiTask extends Model
{
    /** @use HasFactory<AiTaskFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the employee who initiated this task, if any.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    /**
     * Get the customer who initiated this task, if any.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function createdByCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'created_by_customer_id');
    }

    /**
     * Get the store associated with this employee task, if any.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the outfit associated with a render or try-on task.
     *
     * @return BelongsTo<Outfit, $this>
     */
    public function outfit(): BelongsTo
    {
        return $this->belongsTo(Outfit::class);
    }

    /**
     * Cast task payload, simulation flag, and deletion time.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
            'input' => 'array',
            'result' => 'array',
            'deleted_at' => 'datetime',
        ];
    }
}
