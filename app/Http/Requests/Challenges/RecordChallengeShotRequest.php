<?php

namespace App\Http\Requests\Challenges;

use Illuminate\Validation\Rule;

class RecordChallengeShotRequest extends ChallengeMutationRequest
{
    public function rules(): array
    {
        return [...$this->revisionRules(),
            'player_id' => ['required', 'integer', Rule::exists('players', 'id')],
            'shot_type' => ['required', Rule::in(['break', 'pot_attempt', 'safety', 'escape', 'other'])],
            'shot_result' => ['required', Rule::in(['success', 'miss', 'foul'])],
            'ball_types' => ['sometimes', 'array'], 'ball_types.*' => ['string', 'max:20'],
            'foul_points' => ['sometimes', 'integer', 'between:4,7'],
        ];
    }
}
