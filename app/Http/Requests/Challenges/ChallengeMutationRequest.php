<?php

namespace App\Http\Requests\Challenges;

use Illuminate\Foundation\Http\FormRequest;

abstract class ChallengeMutationRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    protected function revisionRules(): array
    {
        return [
            'expected_score_revision' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'uuid', 'max:64'],
        ];
    }
}
