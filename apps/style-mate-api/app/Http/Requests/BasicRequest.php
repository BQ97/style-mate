<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BasicRequest extends FormRequest
{
    /**
     * Route access is protected by middleware; this request validates input only.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Include route parameters so path identifiers are validated with request data.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return array_merge($this->all(), $this->route()?->parameters() ?? []);
    }

    /**
     * Provide shared route identifier rules for requests without body-specific rules.
     *
     * @return array<string, array<int, string>>
     */
    protected function routeParameterRules(): array
    {
        $rules = [];

        foreach (array_keys($this->route()?->parameters() ?? []) as $parameter) {
            $rules[$parameter] = $parameter === 'token'
                ? ['required', 'string', 'min:32', 'max:128']
                : ['required', 'integer', 'min:1'];
        }

        return $rules;
    }

    /**
     * Shared Chinese validation messages; request classes provide endpoint-specific field labels.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute不能为空。',
            'string' => ':attribute必须是字符串。',
            'integer' => ':attribute必须是整数。',
            'numeric' => ':attribute必须是数字。',
            'boolean' => ':attribute必须是布尔值。',
            'array' => ':attribute必须是数组。',
            'file' => ':attribute必须是有效文件。',
            'image' => ':attribute必须是图片文件。',
            'mimes' => ':attribute只支持 :values 格式。',
            'email' => ':attribute格式不正确。',
            'exists' => '所选:attribute不存在。',
            'in' => ':attribute的值不合法。',
            'date' => ':attribute必须是有效日期。',
            'after' => ':attribute必须晚于当前时间。',
            'gte' => ':attribute不能小于:other。',
            'accepted' => '请确认:attribute。',
            'min' => ':attribute的长度、数量或数值不能小于:min。',
            'max' => ':attribute的长度、数量或数值不能大于:max。',
            'unique' => ':attribute已被使用。',
        ];
    }

    /**
     * Translate common field names for validation errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'login_code' => '微信登录凭证',
            'phone_code' => '手机号授权凭证',
            'file' => '上传文件',
            'purpose' => '文件用途',
            'name' => '姓名',
            'nickname' => '昵称',
            'gender' => '适用性别',
            'top_role' => '上身穿着角色',
            'plan_gender' => '方案类型',
            'store_id' => '门店编号',
            'token' => '领取凭证',
            'expires_at' => '失效时间',
            'page' => '页码',
            'per_page' => '每页数量',
            'category' => '衣物类别',
            'subcategory' => '衣物子类别',
            'color' => '主颜色',
            'secondary_color' => '辅助颜色',
            'pattern' => '图案',
            'seasons' => '适用季节',
            'occasions' => '适用场景',
            'source' => '衣物来源',
            'price' => '价格',
            'sale_status' => '可售状态',
            'image_ref' => '图片引用',
            'recognition_task_id' => '衣物识别任务编号',
            'garment_ids' => '衣物编号列表',
            'outfit_id' => '搭配方案编号',
            'person_image_ref' => '人物图片引用',
            'occasion' => '搭配场合',
            'style' => '搭配风格',
            'budget_max' => '预算上限',
            'conditions' => '搭配条件',
            'items' => '搭配单品',
            'title' => '方案标题',
            'description' => '方案说明',
            'customer_name' => '顾客姓名',
            'customer_phone' => '顾客手机号',
            'needs' => '顾客需求',
            'confirmed' => '领取确认',
            'min_price' => '最低价格',
            'max_price' => '最高价格',
            'status' => '状态',
            'membershipId' => '成员关系编号',
            'employeeId' => '员工编号',
            'garmentId' => '衣物编号',
            'taskId' => '任务编号',
            'outfitId' => '方案编号',
            'serviceId' => '服务记录编号',
            'linkId' => '领取入口编号',
        ];
    }
}
