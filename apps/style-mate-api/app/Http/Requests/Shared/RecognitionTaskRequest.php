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
            'file' => ['required_without:image_ref', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:10240'],
            'image_ref' => ['required_without:file', 'string', 'max:2048'],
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
            'file.required_without' => '请选择要上传的衣物照片。',
            'file.file' => '上传内容必须是文件。',
            'file.image' => '上传文件必须是图片。',
            'file.mimes' => '图片仅支持 JPG、JPEG、PNG 或 WebP 格式。',
            'file.extensions' => '图片文件扩展名不正确。',
            'file.max' => '图片大小不能超过 10 MB。',
            'image_ref.required_without' => '请提供待识别图片引用或上传衣物照片。',
            'image_ref.string' => '图片引用格式不正确。',
            'image_ref.max' => '图片引用长度不能超过 2048 个字符。',
        ];
    }
}
