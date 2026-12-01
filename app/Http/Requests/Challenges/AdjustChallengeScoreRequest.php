<?php

namespace App\Http\Requests\Challenges;

use Illuminate\Validation\Rule;

class AdjustChallengeScoreRequest extends ChallengeMutationRequest
{
    public function rules(): array
    {
        return [...$this->revisionRules(), 'adjustments' => ['required', 'array', 'size:1'],
            'adjustments.*.player_id' => ['required', 'integer', Rule::exists('players', 'id')],
            'adjustments.*.action' => ['required', Rule::in(['plus', 'minus'])],
        ];
    }
}
