<?php

namespace App\Http\Requests\Challenges;

class ChallengeActionRequest extends ChallengeMutationRequest
{
    public function rules(): array { return $this->revisionRules(); }
}
