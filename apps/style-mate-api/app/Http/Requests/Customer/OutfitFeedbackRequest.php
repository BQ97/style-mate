<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\BasicRequest;

class OutfitFeedbackRequest extends BasicRequest
{
    /**
     * Validate a supported feedback category and optional explanation.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->routeParameterRules(), [
            'feedback' => ['required', 'in:liked,disliked,unsuitable_scene,color,item,inaccurate,other'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /**
     * Explain unsupported feedback input.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'feedback.required' => '请选择反馈类型。',
            'feedback.in' => '反馈类型不受支持。',
            'comment.max' => '反馈说明不能超过 1000 个字符。',
        ];
    }
}
