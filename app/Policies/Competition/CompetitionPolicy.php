<?php

namespace App\Policies\Competition;

use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\User;

class CompetitionPolicy
{
    public function view(?User $user, Competition $competition): bool
    {
        if ($user && $this->owns($user, $competition)) {
            return true;
        }

        return $competition->status === 'published'
            && in_array($competition->visibility, ['public', 'unlisted'], true);
    }

    public function update(User $user, Competition $competition): bool
    {
        return $this->owns($user, $competition);
    }

    public function manage(User $user, Competition $competition): bool
    {
        return $this->owns($user, $competition);
    }

    private function owns(User $user, Competition $competition): bool
    {
        return (bool) $user->is_organizer
            && Organizer::query()
                ->whereKey($competition->organizer_id)
                ->where('user_id', $user->getKey())
                ->exists();
    }
}
