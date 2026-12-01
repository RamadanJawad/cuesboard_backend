<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitSharedMatchScoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'match_id' => ['prohibited'],
            'finish_type' => ['prohibited'],
            'expected_score_revision' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'adjustments' => ['required', 'array', 'min:1', 'max:100'],
            'adjustments.*.player_id' => ['required', 'integer', 'min:1'],
            'adjustments.*.action' => ['required', Rule::in(['plus', 'minus'])],
        ];
    }
}
