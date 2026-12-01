<?php

namespace App\Http\Requests\Challenges;

class UpdateChallengeUnitScoreRequest extends ChallengeMutationRequest
{
    public function rules(): array
    {
        return [...$this->revisionRules(), 'player_1_points' => ['required', 'integer', 'min:0'], 'player_2_points' => ['required', 'integer', 'min:0']];
    }
}
