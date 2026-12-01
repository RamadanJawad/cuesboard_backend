<?php

namespace App\Services\Challenges;

use App\Models\Challenge;
use App\Models\ChallengeScoringAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ChallengeScoringAccessService
{
    public function state(User $user, Challenge $challenge): array
    {
        return DB::transaction(function () use ($user, $challenge): array {
            $locked = Challenge::query()->whereKey($challenge->id)->lockForUpdate()->firstOrFail();
            $this->authorizeOwner($user, $locked);
            $access = ChallengeScoringAccess::query()->where('challenge_id', $locked->id)->lockForUpdate()->first();
            if ($locked->challenge_statuses !== 'in_progress' && $access && $access->revoked_at === null) {
                $access->revoked_at = now('UTC');
                $access->save();
            }

            return $this->presentState($locked, $access);
        }, 3);
    }

    public function generate(User $user, Challenge $challenge): array
    {
        return $this->issue($user, $challenge, false);
    }

    public function regenerate(User $user, Challenge $challenge): array
    {
        return $this->issue($user, $challenge, true);
    }

    public function revoke(User $user, Challenge $challenge): array
    {
        return DB::transaction(function () use ($user, $challenge): array {
            $locked = Challenge::query()->whereKey($challenge->id)->lockForUpdate()->firstOrFail();
            $this->authorizeOwner($user, $locked);
            $access = ChallengeScoringAccess::query()->where('challenge_id', $locked->id)->lockForUpdate()->first();
            if ($access && $access->revoked_at === null) {
                $access->revoked_at = now('UTC');
                $access->save();
            }

            return $this->presentState($locked, $access);
        }, 3);
    }

    /** Lock and validate a capability inside the Challenge scoring transaction. */
    public function lockUsableAccess(Challenge $challenge, ChallengeScoringAccess $access, string $providedTokenHash): ?ChallengeScoringAccess
    {
        $locked = ChallengeScoringAccess::query()->whereKey($access->getKey())->lockForUpdate()->first();
        if (! $locked
            || (int) $locked->challenge_id !== (int) $challenge->id
            || (int) $locked->created_by_user_id !== (int) $challenge->creator_user_id
            || $locked->revoked_at !== null
            || ! hash_equals((string) $locked->token_hash, $providedTokenHash)) {
            return null;
        }

        if ($challenge->challenge_statuses !== 'in_progress' || ! $this->creatorCanScore($locked->created_by_user_id)) {
            $locked->revoked_at = now('UTC');
            $locked->save();

            return null;
        }

        return $locked;
    }

    /** @return array{access:ChallengeScoringAccess,token:string,url:string} */
    private function issue(User $user, Challenge $challenge, bool $regenerate): array
    {
        return DB::transaction(function () use ($user, $challenge, $regenerate): array {
            $locked = Challenge::query()->whereKey($challenge->id)->lockForUpdate()->firstOrFail();
            $this->authorizeOwner($user, $locked);
            if ($locked->challenge_statuses !== 'in_progress') {
                throw ValidationException::withMessages(['challenge' => 'A scoring link is available only for an in-progress Challenge.']);
            }

            $access = ChallengeScoringAccess::query()->where('challenge_id', $locked->id)->lockForUpdate()->first();
            if (! $regenerate && $access && $access->revoked_at === null) {
                throw new ConflictHttpException('A scoring link is already active. Regenerate it to issue a new link.');
            }

            $token = bin2hex(random_bytes(32));
            if (! $access) {
                $access = ChallengeScoringAccess::query()->create([
                    'challenge_id' => $locked->id,
                    'token_hash' => hash('sha256', $token),
                    'created_by_user_id' => $user->getKey(),
                ]);
            } else {
                $access->token_hash = hash('sha256', $token);
                $access->created_by_user_id = $user->getKey();
                $access->revoked_at = null;
                $access->save();
            }

            $frontend = rtrim((string) config('services.organizer_frontend_url', config('app.url')), '/');
            return [
                'access' => $access->fresh(),
                'token' => $token,
                // Keep the capability in the fragment so it is not sent as an HTTP request or referrer.
                'url' => $frontend.'/shared-challenge-scoring/'.(int) $locked->id.'#'.$token,
            ];
        }, 3);
    }

    private function authorizeOwner(User $user, Challenge $challenge): void
    {
        Gate::forUser($user)->authorize('manage', $challenge);
        if (! $this->creatorCanScore((int) $user->getKey())) {
            abort(403, 'Challenge scoring access is blocked or the Player Profile is unavailable.');
        }
    }

    private function creatorCanScore(int $userId): bool
    {
        $user = User::query()->whereKey($userId)->first();
        $player = $user?->player()->first();
        return $user?->status === 'ACTIVE' && $player !== null && ! $player->admin_blocked;
    }

    private function presentState(Challenge $challenge, ?ChallengeScoringAccess $access): array
    {
        return [
            'challenge_id' => (int) $challenge->id,
            'active' => $access !== null && $access->revoked_at === null && $challenge->challenge_statuses === 'in_progress',
            'revoked_at' => $access?->revoked_at?->toISOString(),
            'created_at' => $access?->created_at?->toISOString(),
            'updated_at' => $access?->updated_at?->toISOString(),
            'raw_token_stored' => false,
        ];
    }
}
