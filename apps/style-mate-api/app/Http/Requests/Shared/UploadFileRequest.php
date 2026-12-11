<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;

class UploadFileRequest extends BasicRequest
{
    /**
     * Validate an allowed image and the purpose for which it will be stored.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:10240'],
            'purpose' => ['required', 'in:avatar,garment,try_on'],
        ];
    }

    /**
     * Explain upload validation failures in Chinese.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'file.required' => '请选择要上传的图片。',
            'file.image' => '上传文件必须是图片。',
            'file.mimes' => '图片仅支持 JPG、JPEG、PNG 或 WebP 格式。',
            'file.extensions' => '图片文件扩展名不正确。',
            'file.max' => '图片大小不能超过 10 MB。',
            'purpose.required' => '请说明文件用途。',
            'purpose.in' => '文件用途不受支持。',
        ];
    }
}
