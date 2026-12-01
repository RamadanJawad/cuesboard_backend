<?php

namespace App\Http\Requests\Challenges;

use Illuminate\Validation\Rule;

class StartChallengeUnitRequest extends ChallengeMutationRequest
{
    public function rules(): array { return [...$this->revisionRules(), 'breaker_player_id' => ['sometimes', 'integer', Rule::exists('players', 'id')]]; }
}
