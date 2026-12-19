<?php

namespace App\Http\Requests\Shared;

class SubjectPhotoRequest extends UploadFileRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'apply_as_default_subject' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $value = $this->input('apply_as_default_subject');

        if (in_array($value, ['true', 'false'], true)) {
            $this->merge(['apply_as_default_subject' => $value === 'true']);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'apply_as_default_subject.boolean' => '应用为默认主体选项格式不正确。',
        ];
    }
}
