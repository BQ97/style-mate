<?php

namespace App\Http\Requests\Shared;

use Illuminate\Support\Str;

trait ValidatesGarmentTitle
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('title'))) {
            $this->merge(['title' => Str::trim($this->input('title'))]);
        }
    }

    /**
     * @return array<int, string>
     */
    protected function garmentTitleRules(bool $creating): array
    {
        return $creating
            ? ['required', 'string', 'min:1', 'max:50']
            : ['sometimes', 'required', 'string', 'min:1', 'max:50'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...parent::attributes(), 'title' => '衣物标题'];
    }
}
