<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;

class PreviewFileRequest extends BasicRequest
{
    /**
     * Validate a private image reference for an authenticated preview.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['file_ref' => ['required', 'string', 'max:2048']];
    }
}
