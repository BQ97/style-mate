<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;

class RecognitionTaskRequest extends BasicRequest
{
    /**
     * Validate the private image reference used by the recognition task.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'image_ref' => ['required', 'string', 'max:2048'],
        ];
    }

    /**
     * Explain why a recognition request was rejected.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'image_ref.required' => '请提供待识别图片引用。',
            'image_ref.string' => '图片引用格式不正确。',
            'image_ref.max' => '图片引用长度不能超过 2048 个字符。',
        ];
    }
}
