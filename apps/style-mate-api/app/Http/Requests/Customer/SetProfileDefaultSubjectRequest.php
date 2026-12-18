<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\BasicRequest;

class SetProfileDefaultSubjectRequest extends BasicRequest
{
    /**
     * Validate the optimistic concurrency value and route subject identifier.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...$this->routeParameterRules(),
            'expected_default_subject_id' => ['present', 'nullable', 'integer', 'min:1'],
        ];
    }
}
