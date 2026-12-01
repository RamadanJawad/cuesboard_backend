<?php

namespace App\Http\Requests\Challenges;

use Illuminate\Validation\Rule;

class CompleteChallengeUnitRequest extends ChallengeMutationRequest
{
    public function rules(): array
    {
        return [...$this->revisionRules(),
            'winner_id' => ['required', 'integer', Rule::exists('players', 'id')],
            'win_reason' => ['nullable', 'string', 'max:255'],
            'finish_type' => ['sometimes', 'nullable', Rule::in(['break_and_run', 'runout'])],
        ];
    }
}
