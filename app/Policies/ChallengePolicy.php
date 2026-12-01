<?php

namespace App\Policies;

use App\Models\Challenge;
use App\Models\User;

class ChallengePolicy
{
    public function manage(User $user, Challenge $challenge): bool
    {
        return (int) $challenge->creator_user_id === (int) $user->getKey();
    }
}
