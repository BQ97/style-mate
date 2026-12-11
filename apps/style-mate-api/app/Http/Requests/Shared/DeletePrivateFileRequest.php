<?php

namespace App\Http\Requests\Shared;

use App\Http\Requests\BasicRequest;

class DeletePrivateFileRequest extends BasicRequest
{
    /**
     * Validate an owner-controlled uploaded image reference.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['file_ref' => ['required', 'string', 'max:2048']];
    }
}
