<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteSharedMatchUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'match_id' => ['prohibited'],
            'expected_score_revision' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'winner_id' => ['required', 'integer', Rule::exists('players', 'id')],
            'finish_type' => ['required', Rule::in(['break_and_run', 'runout'])],
        ];
    }
}
