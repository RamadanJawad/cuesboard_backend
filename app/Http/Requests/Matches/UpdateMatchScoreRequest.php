<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMatchScoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_organizer
            && $this->user()->organizer()->exists();
    }

    public function rules(): array
    {
        return [
            'player_1_score' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'player_2_score' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'expected_score_revision' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ];
    }
}
