<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Shared\PaginatedRequest;

class AiTaskIndexRequest extends PaginatedRequest
{
    /**
     * 校验分页参数和可选的 AI 任务筛选条件。
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'store_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'in:pending,processing,succeeded,failed'],
            'task_type' => ['sometimes', 'in:recognition,try_on,outfit'],
            'operation' => ['sometimes', 'in:recognition,subject_recognition,plan,mannequin_render,try_on'],
            'created_by_employee_id' => ['sometimes', 'integer', 'min:1'],
            'created_by_customer_id' => ['sometimes', 'integer', 'min:1'],
            'created_from' => ['sometimes', 'date_format:Y-m-d'],
            'created_to' => array_filter([
                'sometimes', 'date_format:Y-m-d',
                $this->has('created_from') ? 'after_or_equal:created_from' : null,
            ]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'date_format' => ':attribute必须使用年-月-日格式。',
            'after_or_equal' => ':attribute不能早于:date。',
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'operation' => '任务操作',
            'created_by_employee_id' => '员工编号',
            'created_by_customer_id' => '顾客编号',
            'created_from' => '开始日期',
            'created_to' => '结束日期',
        ]);
    }
}
