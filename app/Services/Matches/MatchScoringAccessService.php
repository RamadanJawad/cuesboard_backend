<?php

namespace App\Services\Matches;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\Matches\MatchScoringAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class MatchScoringAccessService
{
    public function __construct(private readonly WinConditionService $winConditions) {}

    public function state(User $user, CompetitionMatch $match): array
    {
        return DB::transaction(function () use ($user, $match): array {
            [, $lockedMatch] = $this->lockedOwnedMatch($user, $match);
            $access = MatchScoringAccess::query()->where('match_id', $lockedMatch->id)->lockForUpdate()->first();
            if ($lockedMatch->status === 'completed' && $access && $access->revoked_at === null) {
                $access->revoked_at = now('UTC');
                $access->save();
            }

            return $this->presentState($lockedMatch, $access);
        }, 3);
    }

    /** Create an initial capability. Active links must be explicitly regenerated to reveal a new secret. */
    public function generate(User $user, CompetitionMatch $match): array
    {
        return $this->issue($user, $match, false);
    }

    /** Rotate the capability. The prior secret stops working in this same transaction. */
    public function regenerate(User $user, CompetitionMatch $match): array
    {
        return $this->issue($user, $match, true);
    }

    public function revoke(User $user, CompetitionMatch $match): array
    {
        return DB::transaction(function () use ($user, $match): array {
            [, $lockedMatch] = $this->lockedOwnedMatch($user, $match);
            $access = MatchScoringAccess::query()->where('match_id', $lockedMatch->id)->lockForUpdate()->first();
            if ($access && $access->revoked_at === null) {
                $access->revoked_at = now('UTC');
                $access->save();
            }

            return $this->presentState($lockedMatch, $access);
        }, 3);
    }

    /** Return only match-scoped data safe for a bearer capability. */
    public function sharedState(MatchScoringAccess $access, string $providedTokenHash): array
    {
        $result = DB::transaction(function () use ($access, $providedTokenHash): array {
            $initial = MatchScoringAccess::query()->whereKey($access->getKey())->first();
            if (! $initial) {
                return ['gone' => true];
            }

            $competitionId = CompetitionMatch::query()->whereKey($initial->match_id)->value('competition_id');
            $competition = Competition::query()->whereKey($competitionId)->lockForUpdate()->firstOrFail();
            $match = $competition->matches()->whereKey($initial->match_id)->lockForUpdate()->firstOrFail();
            $currentAccess = MatchScoringAccess::query()->whereKey($initial->getKey())->lockForUpdate()->firstOrFail();

            if (! hash_equals((string) $currentAccess->token_hash, $providedTokenHash) || $currentAccess->revoked_at !== null) {
                return ['gone' => true];
            }

            if ($match->status === 'completed') {
                $currentAccess->revoked_at = now('UTC');
                $currentAccess->save();

                return ['gone' => true];
            }

            $unitType = $this->assertEligible($competition, $match);
            $winCondition = $this->winConditions->calculate($competition);
            $currentUnit = $match->matchDetails()->where('status', 'in_progress')->first();
            $nextBreaker = null;
            $currentUnitNumber = $currentUnit?->unit_number;
            if (! $currentUnit) {
                $previousUnit = $match->matchDetails()->where('status', 'completed')->whereNull('voided_at')
                    ->orderByDesc('unit_number')->first();
                $nextBreaker = $this->nextSharedBreaker($competition, $match, $previousUnit);
                $maximumUnitNumber = $match->matchDetails()->max('unit_number');
                $currentUnitNumber = $maximumUnitNumber === null ? null : (int) $maximumUnitNumber + 1;
            }
            $match->load([
                'player1:id,full_name,image,user_id', 'player1.user:id,name',
                'player2:id,full_name,image,user_id', 'player2.user:id,name',
            ]);

            return [
                'gone' => false,
                'data' => [
                    'match' => [
                        'id' => (int) $match->id,
                        'competition_id' => (int) $match->competition_id,
                        'match_number' => (int) $match->match_number,
                        'status' => $match->status,
                        'player_1' => $this->publicPlayer($match->player1),
                        'player_2' => $this->publicPlayer($match->player2),
                        'score' => [
                            'player_1' => (int) $match->player_1_score,
                            'player_2' => (int) $match->player_2_score,
                        ],
                        'score_revision' => (int) $match->score_revision,
                    ],
                    'current_unit' => $currentUnit ? [
                        'id' => (int) $currentUnit->id,
                        'unit_number' => (int) $currentUnit->unit_number,
                        'unit_type' => $currentUnit->unit_type,
                        'status' => $currentUnit->status,
                        'breaker_player_id' => $currentUnit->breaker_player_id ? (int) $currentUnit->breaker_player_id : null,
                    ] : null,
                    'current_unit_number' => $currentUnitNumber === null ? null : (int) $currentUnitNumber,
                    'current_breaker_player_id' => $currentUnit?->breaker_player_id ? (int) $currentUnit->breaker_player_id : null,
                    'next_breaker_player_id' => $nextBreaker,
                    'competition' => [
                        'name' => $competition->name,
                        'type' => $competition->type,
                        'game_type' => $competition->game_type,
                        'discipline' => $competition->discipline,
                        'win_condition_type' => $competition->win_condition_type,
                        'race_to' => $competition->race_to,
                        'best_of' => $competition->best_of,
                        'winning_target' => $winCondition['winning_target'],
                        'maximum_units' => $winCondition['maximum_units'],
                        'unit_type' => $unitType,
                        'scoring_profile' => $winCondition['scoring_profile'] ?? null,
                    ],
                    'can_submit_score' => $match->status === 'in_progress',
                ],
            ];
        }, 3);

        if ($result['gone']) {
            abort(410, 'This shared scoring link has been revoked or the match is complete.');
        }

        return $result['data'];
    }

    /** @return array{access:MatchScoringAccess,token:string,url:string} */
    private function issue(User $user, CompetitionMatch $match, bool $regenerate): array
    {
        return DB::transaction(function () use ($user, $match, $regenerate): array {
            [$competition, $lockedMatch] = $this->lockedOwnedMatch($user, $match);
            $this->assertEligible($competition, $lockedMatch);
            $access = MatchScoringAccess::query()->where('match_id', $lockedMatch->id)->lockForUpdate()->first();

            if (! $regenerate && $access && $access->revoked_at === null) {
                throw new ConflictHttpException('A scoring link is already active. Regenerate it to issue a new link.');
            }

            $token = bin2hex(random_bytes(32));
            if (! $access) {
                $access = MatchScoringAccess::query()->create([
                    'match_id' => $lockedMatch->id,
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
                // The fragment is not sent to the frontend host, proxy logs, or Referrer header.
                // The standalone frontend must read it once and use Authorization: Scoring <token>.
                'url' => $frontend.'/shared-scoring#'.$token,
            ];
        }, 3);
    }

    /** @return array{0:Competition,1:CompetitionMatch} */
    private function lockedOwnedMatch(User $user, CompetitionMatch $match): array
    {
        $competition = Competition::query()->whereKey($match->competition_id)->lockForUpdate()->firstOrFail();
        Gate::forUser($user)->authorize('manage', $competition);
        $current = $competition->matches()->whereKey($match->getKey())->lockForUpdate()->firstOrFail();

        return [$competition, $current];
    }

    private function nextSharedBreaker(Competition $competition, CompetitionMatch $match, ?\App\Models\Matches\MatchDetail $previousUnit): ?int
    {
        if (! $previousUnit) {
            return null;
        }

        $format = strtolower(str_replace([' ', '-'], '_', trim((string) $competition->break_format)));
        if (in_array($format, ['alterante_break', 'alternate_break'], true)) {
            if ((int) $previousUnit->breaker_player_id === (int) $match->player_1_id) return (int) $match->player_2_id;
            if ((int) $previousUnit->breaker_player_id === (int) $match->player_2_id) return (int) $match->player_1_id;
            return null;
        }
        if ($format === 'winner_break' && $previousUnit->winner_id) {
            return (int) $previousUnit->winner_id;
        }

        return null;
    }

    private function assertEligible(Competition $competition, CompetitionMatch $match): string
    {
        if ($match->status !== 'in_progress' || $match->winner_id !== null) {
            throw ValidationException::withMessages(['match' => 'A shared scoring link is available only after a match has been started and before it is completed.']);
        }
        if ($match->is_player_2_bye || ! $match->player_1_id || ! $match->player_2_id) {
            throw ValidationException::withMessages(['match' => 'A shared scoring link requires two assigned match participants.']);
        }
        if ($competition->process_status === 'completed' || $competition->process_status === 'cancelled') {
            throw ValidationException::withMessages(['match' => 'This competition no longer permits scoring.']);
        }

        $profile = collect(config('disciplines'))->firstWhere('name', $competition->discipline)['scoring_profile'] ?? [];
        if (in_array($profile['mode'] ?? null, ['point_based', 'timed_frame'], true)
            || ($profile['result_entry'] ?? null) === 'manual_unit_points') {
            throw ValidationException::withMessages(['competition' => 'Shared quick scoring is not available for point-target, timed, or point-scored unit profiles.']);
        }
        $unitType = $profile['unit_type'] ?? null;
        if (! $unitType) {
            throw ValidationException::withMessages(['competition' => 'Shared scoring supports Pool racks and Snooker frames only.']);
        }

        $config = $this->winConditions->calculate($competition);
        if ((int) $match->player_1_score >= $config['winning_target']
            || (int) $match->player_2_score >= $config['winning_target']) {
            throw ValidationException::withMessages(['match' => 'The match has reached its winning target and cannot receive a new scoring link.']);
        }
        $breakFormat = strtolower(str_replace([' ', '-'], '_', trim((string) $competition->break_format)));
        if (! in_array($breakFormat, ['alterante_break', 'alternate_break', 'winner_break'], true)) {
            throw ValidationException::withMessages(['break_format' => 'The match must use a supported break format before shared scoring can be enabled.']);
        }

        $activeUnit = $match->matchDetails()->where('status', 'in_progress')->first();
        if (! $activeUnit && ! $match->matchDetails()->exists()) {
            throw ValidationException::withMessages(['match' => 'Start the match through the Organizer scoring flow before generating shared access.']);
        }
        if ($activeUnit && $activeUnit->unit_type !== $unitType) {
            throw ValidationException::withMessages(['unit' => 'This match uses a scoring unit that is incompatible with its current game type.']);
        }

        return $unitType;
    }

    private function presentState(CompetitionMatch $match, ?MatchScoringAccess $access): array
    {
        return [
            'match_id' => (int) $match->id,
            'active' => $access !== null && $access->revoked_at === null && $match->status !== 'completed',
            'revoked_at' => $access?->revoked_at?->toISOString(),
            'created_at' => $access?->created_at?->toISOString(),
            'updated_at' => $access?->updated_at?->toISOString(),
            'raw_token_stored' => false,
        ];
    }

    private function publicPlayer($player): ?array
    {
        if (! $player) {
            return null;
        }

        return [
            'id' => (int) $player->id,
            'name' => $player->full_name ?: $player->user?->name,
            'image' => $player->image,
        ];
    }
}
