<?php

namespace App\Services\Matches;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\Matches\MatchDetail;
use App\Models\Matches\MatchShot;
use App\Models\Matches\MatchScoringAccess;
use App\Models\Matches\MatchScoringSubmission;
use App\Models\Player\Player;
use App\Models\Subscription;
use App\Models\User;
use App\Events\MatchScoreUpdated;
use Illuminate\Auth\Access\AuthorizationException;
use App\Services\Notifications\DatabaseNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class MatchScoringService
{
    public function __construct(
        private readonly WinConditionService $winConditions,
        private readonly CompetitionMatchWinnerService $winnerService,
        private readonly DatabaseNotificationService $notifications,
        private readonly DisciplineScoringRules $scoringRules,
        private readonly BreakSequenceRules $breakSequenceRules,
    ) {}

    public function state(User $user, CompetitionMatch $match): array
    {
        $competition = $match->competition;
        Gate::forUser($user)->authorize('manage', $competition);
        return $this->buildState($match);
    }

    private function buildState(CompetitionMatch $match): array
    {
        $competition = $match->competition;
        $match->load(['player1.user', 'player1.country', 'player2.user', 'player2.country', 'matchDetails' => fn ($q) => $q->orderBy('unit_number'), 'matchDetails.breaker', 'matchDetails.winner']);
        $config = $this->winConditions->calculate($competition);
        $units = $match->matchDetails;
        $current = $units->firstWhere('status', 'in_progress');
        $current?->load(['shots' => fn ($q) => $q->orderBy('shot_number')]);
        $completedUnits = $units->filter(fn ($unit) => $unit->status === 'completed' && $unit->voided_at === null)->values();
        $completed = $completedUnits->count();
        $validBreakFormat = in_array($this->normalizedBreakFormat($competition), ['alternate', 'winner'], true);
        $nextBreaker = $current ? $current->breaker_player_id : ($match->status === 'completed' ? null : $this->nextBreaker($competition, $match, $completedUnits->last()));
        return [
            'match' => $match,
            'competition' => $competition,
            'win_condition_type' => $competition->win_condition_type,
            'scoring_profile' => $config['scoring_profile'] ?? null,
            'scoring_mode' => $config['mode'] ?? 'rack_based',
            'winning_target' => $config['winning_target'],
            'maximum_units' => $config['maximum_units'],
            'break_format' => $competition->break_format,
            'completed_units_count' => $completed,
            'current_unit_number' => $current?->unit_number,
            'match_completed' => $match->status === 'completed',
            'can_start_match' => $validBreakFormat && $match->status === 'ready' && !$match->is_player_2_bye && $match->player_1_id && $match->player_2_id && !$current,
            'can_start_next_unit' => $validBreakFormat && $match->status === 'in_progress' && !$current && $completed > 0 && !$this->isTargetReached($match, $config['winning_target']) && $completed < $config['maximum_units'],
            'can_record_shot' => $match->status === 'in_progress' && $current !== null,
            'can_complete_unit' => $match->status === 'in_progress' && $current !== null,
            'current_breaker_player_id' => $current?->breaker_player_id,
            'next_breaker_player_id' => $current ? null : $nextBreaker,
            'current_unit' => $current,
            'history' => $completedUnits,
            'current_player_id' => null,
            'current_snooker_break' => null,
            'turn_tracking_supported' => false,
        ];
    }

    public function start(User $user, CompetitionMatch $match, int $breakerId): array
    {
        return DB::transaction(function () use ($user, $match, $breakerId) {
            [$competition, $current] = $this->lockedOwnedMatch($user, $match);
            $config = $this->winConditions->calculate($competition);
            $this->assertBreakFormat($competition);
            if ($current->status !== 'ready' || $current->is_player_2_bye || !$current->player_1_id || !$current->player_2_id || $current->matchDetails()->where('status', 'in_progress')->exists()) {
                throw ValidationException::withMessages(['match' => 'Only a ready match with two assigned players and no active unit can be started.']);
            }
            if (!in_array($breakerId, [(int) $current->player_1_id, (int) $current->player_2_id], true)) {
                throw ValidationException::withMessages(['breaker_player_id' => 'The first breaker must be one of the match participants.']);
            }
            $type = $this->unitType($competition);
            $now = now('UTC');
            $current->status = 'in_progress';
            $current->started_at = $now; // replaces generated planned start when play actually begins
            $current->finished_at = null; // generated planned end is no longer applicable once play starts
            $current->save();
            $current->load(['player1.user', 'player2.user']);
            foreach ([$current->player1, $current->player2] as $player) {
                $recipient = $player?->user;
                if (! $player || $player->admin_blocked || ! $recipient || $recipient->status !== 'ACTIVE'
                    || (int) $recipient->getKey() === (int) $user->getKey()) {
                    continue;
                }

                $opponent = (int) $player->getKey() === (int) $current->player_1_id
                    ? $current->player2
                    : $current->player1;
                $opponentName = $opponent?->full_name ?: $opponent?->user?->name ?: 'your opponent';
                $opponentNameAr = $opponent?->full_name ?: $opponent?->user?->name ?: 'منافسك';
                $this->notifications->dispatchSimple(
                    [$recipient],
                    'match.started',
                    'Match Started',
                    sprintf('Your match against %s in %s has started.', $opponentName, $competition->name),
                    'بدأت المباراة',
                    sprintf('بدأت مباراتك أمام %s في %s.', $opponentNameAr, $competition->name),
                    'match',
                    $current->getKey(),
                    'match:'.$current->getKey().':started',
                );
            }
            $unit = $current->matchDetails()->create([
                'unit_number' => 1, 'unit_type' => $type, 'breaker_player_id' => $breakerId,
                'player_1_points' => 0, 'player_2_points' => 0, 'status' => 'in_progress', 'started_at' => $now,
            ]);
            return $this->state($user, $current->fresh());
        }, 3);
    }

    public function startNextUnit(User $user, CompetitionMatch $match): array
    {
        return DB::transaction(function () use ($user, $match) {
            [$competition, $current] = $this->lockedOwnedMatch($user, $match);
            $this->startNextUnitWithinTransaction($competition, $current);
            return $this->state($user, $current->fresh());
        }, 3);
    }

    public function setFrameScore(User $user, CompetitionMatch $match, MatchDetail $unit, int $p1, int $p2): array
    {
        return DB::transaction(function () use ($user, $match, $unit, $p1, $p2) {
            [, $current, $lockedUnit] = $this->lockedOwnedUnit($user, $match, $unit);
            $profile = $this->disciplineProfile($current->competition);
            $pointEntryAllowed = $lockedUnit->unit_type === 'frame'
                || (($profile['result_entry'] ?? null) === 'manual_unit_points')
                || (($profile['mode'] ?? null) === 'point_based');
            if (!$pointEntryAllowed) throw ValidationException::withMessages(['unit' => 'Manual point scoring is not available for this discipline.']);
            if ($current->status !== 'in_progress' || $lockedUnit->status !== 'in_progress') throw ValidationException::withMessages(['unit' => 'Scores can only be changed on an active unit.']);
            if ($lockedUnit->shots()->exists()) throw ValidationException::withMessages(['score' => 'Manual scores cannot be changed after detailed shots have been recorded.']);
            $lockedUnit->player_1_points = $p1; $lockedUnit->player_2_points = $p2; $lockedUnit->save();
            return $this->state($user, $current->fresh());
        }, 3);
    }

    public function recordShot(User $user, CompetitionMatch $match, MatchDetail $unit, array $data): array
    {
        return DB::transaction(function () use ($user, $match, $unit, $data) {
            [$competition, $current, $lockedUnit] = $this->lockedOwnedUnit($user, $match, $unit);
            if (in_array($competition->discipline, [
                'Straight Pool (14.1 Continuous)', 'One Pocket', 'Bank Pool',
            ], true)) {
                throw ValidationException::withMessages(['shot' => 'This discipline requires manual result entry; its game-specific shot state is not represented by the generic shot log.']);
            }
            $playerId = (int) $data['player_id'];
            if (!in_array($playerId, [(int) $current->player_1_id, (int) $current->player_2_id], true)) throw ValidationException::withMessages(['player_id' => 'The player must be assigned to this match.']);
            $balls = $data['ball_types'] ?? [];
            if (!is_array($balls)) throw ValidationException::withMessages(['ball_types' => 'The ball_types field must be an array.']);
            $calculation = $this->scoringRules->calculateShot(
                (string) $competition->game_type,
                (string) $competition->discipline,
                $balls,
                (string) $data['shot_result'],
                array_key_exists('foul_points', $data) ? (int) $data['foul_points'] : null,
            );
            $snooker = $calculation['is_snooker'];
            $foul = $calculation['is_foul'];
            $points = $calculation['points_awarded'];
            if ($snooker) {
                if (!$lockedUnit->shots()->exists() && ((int) $lockedUnit->player_1_points > 0 || (int) $lockedUnit->player_2_points > 0)) {
                    throw ValidationException::withMessages(['shot' => 'Detailed shots cannot be added after a manual frame score has been entered.']);
                }
            }
            $existing = $lockedUnit->shots()->where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
            if ($existing) {
                $samePayload = (int) $existing->player_id === $playerId
                    && $existing->shot_type === $data['shot_type']
                    && $existing->shot_result === $data['shot_result']
                    && $existing->ball_types === array_values($balls)
                    && (int) $existing->points_awarded === $points
                    && (bool) $existing->is_foul === $foul;
                if (!$samePayload) throw ValidationException::withMessages(['idempotency_key' => 'This idempotency_key was already used with a different shot payload.']);
                return ['state' => $this->state($user, $current->fresh()), 'shot' => $existing, 'idempotent_replay' => true];
            }
            $this->assertActiveUnit($current, $lockedUnit);
            $last = $lockedUnit->shots()->orderByDesc('shot_number')->lockForUpdate()->first();
            $visit = $last ? (int) $last->visit_number + ((int) $last->player_id === $playerId ? 0 : 1) : 1;
            $shot = $lockedUnit->shots()->create([
                'idempotency_key' => $data['idempotency_key'], 'player_id' => $playerId,
                'shot_number' => ((int) $last?->shot_number) + 1, 'visit_number' => $visit,
                'shot_type' => $data['shot_type'], 'shot_result' => $data['shot_result'], 'ball_types' => $balls,
                'balls_potted' => $data['shot_result'] === 'success' ? count($balls) : 0,
                'points_awarded' => $points, 'is_foul' => $foul,
            ]);
            if ($snooker && $points > 0) {
                $creditedPlayer = $foul ? ((int) $current->player_1_id === $playerId ? (int) $current->player_2_id : (int) $current->player_1_id) : $playerId;
                $column = (int) $current->player_1_id === $creditedPlayer ? 'player_1_points' : 'player_2_points';
                $lockedUnit->{$column} = (int) $lockedUnit->{$column} + $points;
                $lockedUnit->save();
            }
            return ['state' => $this->state($user, $current->fresh()), 'shot' => $shot, 'idempotent_replay' => false];
        }, 3);
    }

    public function undoShot(User $user, CompetitionMatch $match, MatchDetail $unit): array
    {
        return DB::transaction(function () use ($user, $match, $unit) {
            [$competition, $current, $lockedUnit] = $this->lockedOwnedUnit($user, $match, $unit);
            $this->assertActiveUnit($current, $lockedUnit);
            $shots = $lockedUnit->shots()->orderBy('shot_number')->lockForUpdate()->get();
            if ($shots->isEmpty()) throw ValidationException::withMessages(['shot' => 'There is no shot to undo.']);
            $isSnooker = str_contains(strtolower((string) ($competition->game_type.' '.$competition->discipline)), 'snooker');
            if (!$isSnooker && ($lockedUnit->player_1_points || $lockedUnit->player_2_points)) throw ValidationException::withMessages(['shot' => 'Undo is unsafe because this unit contains points not reconstructable from its shots.']);
            $shots->last()->delete();
            if ($isSnooker) {
                $p1 = $p2 = 0;
                foreach ($lockedUnit->shots()->orderBy('shot_number')->get() as $shot) {
                    if (!$shot->points_awarded) continue;
                    $credited = $shot->is_foul
                        ? ((int) $current->player_1_id === (int) $shot->player_id ? (int) $current->player_2_id : (int) $current->player_1_id)
                        : (int) $shot->player_id;
                    if ($credited === (int) $current->player_1_id) $p1 += (int) $shot->points_awarded; else $p2 += (int) $shot->points_awarded;
                }
                $lockedUnit->player_1_points = $p1; $lockedUnit->player_2_points = $p2; $lockedUnit->save();
                // Reassign visit numbers deterministically after removing the latest event.
                $visit = 0; $priorPlayer = null;
                foreach ($lockedUnit->shots()->orderBy('shot_number')->get() as $shot) {
                    if ($priorPlayer !== (int) $shot->player_id) $visit++;
                    $shot->visit_number = $visit; $shot->save(); $priorPlayer = (int) $shot->player_id;
                }
            }
            return $this->state($user, $current->fresh());
        }, 3);
    }

    public function completeUnit(User $user, CompetitionMatch $match, MatchDetail $unit, int $winnerId, ?string $reason, ?string $finishType = null): array
    {
        $result = DB::transaction(function () use ($user, $match, $unit, $winnerId, $reason, $finishType) {
            [$competition, $current, $lockedUnit] = $this->lockedOwnedUnit($user, $match, $unit);
            $wasLiveAtScoringStart = $current->status === 'in_progress';
            $competitionWasPublicAtScoringStart = $competition->status === 'published'
                && $competition->visibility === 'public';
            $completion = $this->completeUnitWithinTransaction($competition, $current, $lockedUnit, $winnerId, $reason, (int) $user->getKey(), $finishType);
            $persistedMatch = $completion['match'];
            $state = $this->state($user, $persistedMatch);

            return [
                'response' => [
                    'state' => $state, 'completed_unit' => $completion['completed_unit'],
                    'next_match' => $completion['next_match'],
                    'next_match_created' => $completion['next_match_created'],
                    'loser_next_match' => $completion['loser_next_match'],
                    'loser_next_match_created' => $completion['loser_next_match_created'],
                    'advancement' => $completion['next_match']
                        ? 'advanced_to_next_bracket_round'
                        : ($completion['loser_next_match'] ? 'advanced_to_losers_bracket' : null),
                ],
                'score_changed' => $completion['previous_score'] !== [(int) $persistedMatch->player_1_score, (int) $persistedMatch->player_2_score],
                'was_live_at_scoring_start' => $wasLiveAtScoringStart,
                'competition_was_public_at_scoring_start' => $competitionWasPublicAtScoringStart,
                'match' => $persistedMatch,
            ];
        }, 3);

        if ($result['score_changed'] && $result['was_live_at_scoring_start']
            && $result['competition_was_public_at_scoring_start']
            && in_array($result['match']->status, ['in_progress', 'completed'], true)) {
            try {
                MatchScoreUpdated::dispatch(
                    $result['match'],
                    $result['was_live_at_scoring_start'],
                    $result['competition_was_public_at_scoring_start'],
                );
            } catch (Throwable $exception) {
                // The score transaction has committed; queue/broadcast failures must not fail scoring.
                report($exception);
            }
        }

        return $result['response'];
    }

    /** Commit one rack/frame winner through the same domain path used by Organizer scoring. */
    private function completeUnitWithinTransaction(Competition $competition, CompetitionMatch $match, MatchDetail $unit, int $winnerId, ?string $reason, ?int $actorUserId = null, ?string $finishType = null): array
    {
        $config = $this->winConditions->calculate($competition);
        $this->assertActiveUnit($match, $unit);
        if (! in_array($winnerId, [(int) $match->player_1_id, (int) $match->player_2_id], true)) {
            throw ValidationException::withMessages(['winner_id' => 'The winner must be one of the match participants.']);
        }

        if ($finishType !== null) {
            if (! in_array($finishType, ['break_and_run', 'runout'], true)) {
                throw ValidationException::withMessages(['finish_type' => 'The selected finish type is not supported.']);
            }
            if (! $this->supportsRackFinishType($competition, $unit)) {
                throw ValidationException::withMessages(['finish_type' => 'Break & Run and Runout are available only for Pool rack disciplines.']);
            }
            if ($finishType === 'break_and_run' && (int) $unit->breaker_player_id !== $winnerId) {
                throw ValidationException::withMessages(['finish_type' => 'A Break & Run winner must be the recorded breaker.']);
            }
        }

        $profile = $config['scoring_profile'] ?? [];
        $pointBased = ($config['mode'] ?? null) === 'point_based';
        if ($pointBased || ($profile['result_entry'] ?? null) === 'manual_unit_points') {
            $target = $pointBased ? $config['winning_target'] : (int) ($profile['unit_target'] ?? 0);
            $this->scoringRules->assertManualUnitWinner(
                (int) ($unit->player_1_points ?? 0), (int) ($unit->player_2_points ?? 0),
                (int) $match->player_1_id, (int) $match->player_2_id, $winnerId, (int) $target,
            );
        } elseif (($profile['mode'] ?? null) === 'timed_frame') {
            $p1Points = (int) ($unit->player_1_points ?? 0);
            $p2Points = (int) ($unit->player_2_points ?? 0);
            if ($p1Points === $p2Points && $reason !== 'blue_ball_shootout') {
                throw ValidationException::withMessages(['win_reason' => 'A tied Shoot-Out frame must be resolved using the blue-ball shootout.']);
            }
            if ($p1Points !== $p2Points) {
                $scoreWinner = $p1Points > $p2Points ? (int) $match->player_1_id : (int) $match->player_2_id;
                if ($scoreWinner !== $winnerId) throw ValidationException::withMessages(['winner_id' => 'The selected winner must match the recorded frame points.']);
            }
        } elseif (($profile['mode'] ?? null) === 'frame_based'
            && in_array($competition->discipline, ['6-Red Snooker', '10-Red Snooker'], true)
            && max((int) ($unit->player_1_points ?? 0), (int) ($unit->player_2_points ?? 0)) > 0) {
            $this->scoringRules->assertEnteredFrameWinner(
                $unit->player_1_points === null ? null : (int) $unit->player_1_points,
                $unit->player_2_points === null ? null : (int) $unit->player_2_points,
                (int) $match->player_1_id, (int) $match->player_2_id, $winnerId,
            );
        }

        $previousScore = [(int) $match->player_1_score, (int) $match->player_2_score];
        $p1 = $match->matchDetails()->where('status', 'completed')->whereNull('voided_at')->where('winner_id', $match->player_1_id)->count();
        $p2 = $match->matchDetails()->where('status', 'completed')->whereNull('voided_at')->where('winner_id', $match->player_2_id)->count();
        $p1 += $winnerId === (int) $match->player_1_id ? 1 : 0;
        $p2 += $winnerId === (int) $match->player_2_id ? 1 : 0;
        if ($p1 + $p2 > $config['maximum_units']) {
            throw ValidationException::withMessages(['unit' => 'Completing this unit would exceed the configured maximum number of units.']);
        }

        $unit->winner_id = $winnerId;
        $unit->finish_type = $finishType;
        $unit->voided_at = null;
        $unit->win_reason = $reason;
        $unit->status = 'completed';
        $unit->finished_at = now('UTC');
        $unit->number_of_units_player_1 = $p1;
        $unit->number_of_units_player_2 = $p2;
        $unit->save();

        $match->player_1_score = $pointBased ? (int) ($unit->player_1_points ?? 0) : $p1;
        $match->player_2_score = $pointBased ? (int) ($unit->player_2_points ?? 0) : $p2;
        $match->score_revision = (int) $match->score_revision + 1;
        $match->save();

        $advancement = null;
        if (($pointBased && max((int) $unit->player_1_points, (int) $unit->player_2_points) >= $config['winning_target'])
            || (!$pointBased && ($p1 >= $config['winning_target'] || $p2 >= $config['winning_target']))) {
            $advancement = $this->winnerService->finalizeWinnerWithinTransaction($competition, $match, $winnerId, $actorUserId);
        }

        return [
            'match' => $match->fresh(),
            'completed_unit' => $unit->fresh(),
            'previous_score' => $previousScore,
            'next_match' => $advancement['next_match'] ?? null,
            'next_match_created' => $advancement['next_match_created'] ?? false,
            'loser_next_match' => $advancement['loser_next_match'] ?? null,
            'loser_next_match_created' => $advancement['loser_next_match_created'] ?? false,
        ];
    }

    private function startNextUnitWithinTransaction(Competition $competition, CompetitionMatch $match): MatchDetail
    {
        $config = $this->winConditions->calculate($competition);
        $this->assertBreakFormat($competition);
        if ($match->status !== 'in_progress') {
            throw ValidationException::withMessages(['match' => 'The match must be in progress to start another unit.']);
        }

        $units = $match->matchDetails()->orderBy('unit_number')->lockForUpdate()->get();
        if ($units->contains(fn ($unit) => $unit->status === 'in_progress')) {
            throw ValidationException::withMessages(['unit' => 'Complete the active unit before starting another.']);
        }
        $completedUnits = $units->filter(fn ($unit) => $unit->status === 'completed' && $unit->voided_at === null);
        $completed = $completedUnits->count();
        if (($config['mode'] ?? null) === 'point_based' || $this->isTargetReached($match, $config['winning_target'])) {
            throw ValidationException::withMessages(['match' => 'The winning target has already been reached.']);
        }
        if ($completed >= $config['maximum_units']) {
            throw ValidationException::withMessages(['unit' => 'The competition maximum number of units has been reached.']);
        }
        $previous = $completedUnits->last();
        if (! $previous) {
            throw ValidationException::withMessages(['unit' => 'The first unit must be started with the match.']);
        }

        return $match->matchDetails()->create([
            'unit_number' => ((int) $units->max('unit_number')) + 1,
            'unit_type' => $this->unitType($competition),
            'breaker_player_id' => $this->nextBreaker($competition, $match, $previous),
            'player_1_points' => 0,
            'player_2_points' => 0,
            'status' => 'in_progress',
            'started_at' => now('UTC'),
        ]);
    }

    /**
     * Submit a single atomic draft through the existing rack/frame completion workflow.
     * A minus reopens only the latest completed unit if no later unit has started.
     */
    public function submitSharedAdjustments(MatchScoringAccess $access, string $providedTokenHash, array $payload): array
    {
        return $this->submitScoreDraft($payload, null, null, $access, $providedTokenHash);
    }

    /** Submit the same atomic draft on behalf of the authenticated match owner. */
    public function submitOrganizerAdjustments(User $user, CompetitionMatch $match, array $payload): array
    {
        return $this->submitScoreDraft($payload, $user, $match);
    }

    /**
     * Shared-link and authenticated Organizer submissions use the same locked
     * transaction and scoring operation. The caller context only changes how
     * the match is selected, authorized, and attributed in the audit row.
     */
    private function submitScoreDraft(
        array $payload,
        ?User $actor,
        ?CompetitionMatch $routeMatch = null,
        ?MatchScoringAccess $access = null,
        ?string $providedTokenHash = null,
    ): array {
        $adjustments = array_values(array_map(fn (array $item) => [
            'player_id' => (int) $item['player_id'],
            'action' => (string) $item['action'],
        ], $payload['adjustments']));

        $result = DB::transaction(function () use ($access, $providedTokenHash, $actor, $routeMatch, $payload, $adjustments): array {
            $initialAccess = $access
                ? MatchScoringAccess::query()->whereKey($access->getKey())->first()
                : null;
            if ($access && ! $initialAccess) {
                return ['gone' => true];
            }

            $matchId = $access ? $initialAccess->match_id : $routeMatch?->getKey();
            abort_if($matchId === null, 404);
            $competitionId = CompetitionMatch::query()->whereKey($matchId)->value('competition_id');
            $competition = Competition::query()->whereKey($competitionId)->lockForUpdate()->firstOrFail();
            if ($actor) {
                Gate::forUser($actor)->authorize('manage', $competition);
            }
            $match = $competition->matches()->whereKey($matchId)->lockForUpdate()->firstOrFail();
            $lockedAccess = $initialAccess
                ? MatchScoringAccess::query()->whereKey($initialAccess->id)->lockForUpdate()->firstOrFail()
                : null;

            if ($lockedAccess && ! hash_equals((string) $lockedAccess->token_hash, (string) $providedTokenHash)) {
                return ['gone' => true];
            }

            $idempotencyScope = $lockedAccess
                ? 'access:'.$lockedAccess->id
                : 'organizer:'.$actor->id.':match:'.$match->id;
            $stored = MatchScoringSubmission::query()
                ->where('match_id', $match->id)
                ->where('idempotency_scope', $idempotencyScope)
                ->where('idempotency_key', $payload['idempotency_key'])
                ->lockForUpdate()
                ->first();
            if ($stored) {
                $storedRequest = array_values(array_map(fn (array $item) => [
                    'player_id' => (int) $item['player_id'],
                    'action' => (string) $item['action'],
                ], $stored->adjustments ?? []));
                if ($storedRequest !== $adjustments) {
                    throw new ConflictHttpException('This idempotency_key was already used with a different adjustment payload.');
                }

                return ['idempotent_replay' => true, 'match' => $match->fresh(), 'advancement' => null];
            }

            if ($lockedAccess && ($lockedAccess->revoked_at !== null || $match->status === 'completed')) {
                if ($match->status === 'completed' && $lockedAccess->revoked_at === null) {
                    $lockedAccess->revoked_at = now('UTC');
                    $lockedAccess->save();
                }

                return ['gone' => true];
            }

            if ($match->status === 'completed'
                && collect($adjustments)->contains(fn (array $adjustment) => $adjustment['action'] === 'minus')) {
                throw new ConflictHttpException('This match is complete. Score corrections cannot reverse its recorded winner or competition progression.');
            }

            $this->assertSharedScoringMatch($competition, $match);

            if ((int) $match->score_revision !== (int) $payload['expected_score_revision']) {
                throw new ConflictHttpException('Score revision is stale. Reload the authoritative match scoring state before submitting.');
            }

            $this->validateAdjustmentSequence($competition, $match, $adjustments);
            $previousScore = [(int) $match->player_1_score, (int) $match->player_2_score];
            $auditActions = [];
            $lastAdvancement = null;
            $wasLive = $match->status === 'in_progress';
            $wasPublic = $competition->status === 'published' && $competition->visibility === 'public';

            foreach ($adjustments as $adjustment) {
                $playerId = $adjustment['player_id'];
                if ($adjustment['action'] === 'plus') {
                    $unit = $match->matchDetails()->where('status', 'in_progress')->lockForUpdate()->first();
                    if (! $unit) {
                        $unit = $this->startNextUnitWithinTransaction($competition, $match);
                    }
                    $performerUserId = $actor?->getKey() ?? Player::query()->whereKey($playerId)->value('user_id');
                    $completion = $this->completeUnitWithinTransaction($competition, $match, $unit, $playerId, 'shared_score_plus', $performerUserId === null ? null : (int) $performerUserId);
                    $match = $completion['match'];
                    $lastAdvancement = $completion;
                    $auditActions[] = [
                        ...$adjustment,
                        'match_detail_id' => (int) $completion['completed_unit']->id,
                    ];
                } else {
                    $correction = $this->correctLatestPlayerWinWithinTransaction($match, $playerId);
                    $match = $match->fresh();
                    $auditActions[] = [
                        ...$adjustment,
                        'match_detail_id' => (int) $correction['unit']->id,
                        'correction_status' => $correction['correction_status'],
                        'corrected_unit_previous_state' => $correction['previous_state'],
                    ];
                }
            }

            MatchScoringSubmission::query()->create([
                'match_id' => $match->id,
                'match_scoring_access_id' => $lockedAccess?->id,
                'actor_user_id' => $actor?->id,
                'idempotency_scope' => $idempotencyScope,
                'idempotency_key' => $payload['idempotency_key'],
                'action_type' => 'score_adjustments',
                'previous_player_1_score' => $previousScore[0],
                'previous_player_2_score' => $previousScore[1],
                'new_player_1_score' => (int) $match->player_1_score,
                'new_player_2_score' => (int) $match->player_2_score,
                'score_revision' => (int) $match->score_revision,
                'adjustments' => $auditActions,
                'created_at' => now('UTC'),
            ]);

            return [
                'idempotent_replay' => false,
                'match' => $match->fresh(),
                'advancement' => $lastAdvancement,
                'was_live' => $wasLive,
                'was_public' => $wasPublic,
            ];
        }, 3);

        if ($result['gone'] ?? false) {
            abort(410, 'This shared scoring link has been revoked or the match is complete.');
        }

        $match = $result['match'];
        $advancement = $result['advancement'] ?? null;
        if (! $result['idempotent_replay']) {
            $this->broadcastCommittedScore($match, (bool) $result['was_live'], (bool) $result['was_public']);
        }

        return [
            'match_id' => (int) $match->id,
            'status' => $match->status,
            'score' => [
                'player_1' => (int) $match->player_1_score,
                'player_2' => (int) $match->player_2_score,
            ],
            'score_revision' => (int) $match->score_revision,
            'winner_id' => $match->winner_id ? (int) $match->winner_id : null,
            'idempotent_replay' => (bool) $result['idempotent_replay'],
            'next_match' => ($advancement['next_match'] ?? null) ? [
                'id' => (int) $advancement['next_match']->id,
                'match_number' => (int) $advancement['next_match']->match_number,
            ] : null,
            'next_match_created' => (bool) ($advancement['next_match_created'] ?? false),
            'loser_next_match' => ($advancement['loser_next_match'] ?? null) ? [
                'id' => (int) $advancement['loser_next_match']->id,
                'match_number' => (int) $advancement['loser_next_match']->match_number,
            ] : null,
        ];
    }

    /**
     * Set a match-level result when the match has no unit history.
     * Completed unit history remains authoritative and cannot be overwritten here.
     *
     * @param array{player_1_score: int|string, player_2_score: int|string, expected_score_revision: int|string, idempotency_key: string} $payload
     * @return array{match: CompetitionMatch, idempotent_replay: bool, advancement: ?array, was_live: bool, was_public: bool}
     */
    public function updateMatchScore(User $user, CompetitionMatch $match, array $payload): array
    {
        $player1Score = (int) $payload['player_1_score'];
        $player2Score = (int) $payload['player_2_score'];
        if ($player1Score === $player2Score) {
            throw ValidationException::withMessages(['player_1_score' => 'A completed match score must have a clear winner.']);
        }
        $winnerId = $player1Score > $player2Score ? (int) $match->player_1_id : (int) $match->player_2_id;
        $idempotencyScope = 'organizer-match-score:'.$match->getKey().':'.$user->getKey();
        $expectedRevision = (int) $payload['expected_score_revision'];
        $idempotencyKey = (string) $payload['idempotency_key'];
        $action = [
            'action' => 'set_match_score',
            'player_1_score' => $player1Score,
            'player_2_score' => $player2Score,
            'winner_id' => $winnerId,
            'expected_score_revision' => $expectedRevision,
        ];

        $result = DB::transaction(function () use (
            $user,
            $match,
            $player1Score,
            $player2Score,
            $winnerId,
            $expectedRevision,
            $idempotencyScope,
            $idempotencyKey,
            $action,
        ): array {
            [$competition, $current] = $this->lockedOwnedMatch($user, $match);
            $wasLive = $current->status === 'in_progress';
            $wasPublic = $competition->status === 'published' && $competition->visibility === 'public';

            $stored = MatchScoringSubmission::query()
                ->where('match_id', $current->getKey())
                ->where('idempotency_scope', $idempotencyScope)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($stored) {
                $storedAction = collect($stored->adjustments ?? [])->first();
                if ($stored->action_type !== 'organizer_match_score' || $storedAction !== $action) {
                    throw new ConflictHttpException('This idempotency_key was already used with a different match score payload.');
                }

                return [
                    'match' => $current->fresh(),
                    'idempotent_replay' => true,
                    'advancement' => null,
                    'was_live' => false,
                    'was_public' => $wasPublic,
                ];
            }

            if ((int) $current->score_revision !== $expectedRevision) {
                throw new ConflictHttpException('Score revision is stale. Reload the authoritative match scoring state before submitting.');
            }
            if ($current->is_player_2_bye || $current->player_1_id === null || $current->player_2_id === null) {
                throw ValidationException::withMessages(['match' => 'A match-level score requires two assigned players and cannot be used for a bye.']);
            }
            if ($current->matchDetails()->exists()) {
                throw new ConflictHttpException('This match has score unit history. Update its score through the unit scoring workflow.');
            }

            if ($current->status === 'completed') {
                if ($current->winner_id === null || (int) $current->winner_id !== $winnerId) {
                    throw new ConflictHttpException('The submitted score cannot reverse the winner already recorded for this match.');
                }
                $this->assertCanSetScoreAfterMatchCompletion($competition);
            } elseif (! in_array($current->status, ['ready', 'in_progress'], true) || $current->winner_id !== null) {
                throw new ConflictHttpException('A match-level result can only be recorded for a ready or in-progress match without a winner.');
            }

            $previousScore = [(int) $current->player_1_score, (int) $current->player_2_score];
            $current->player_1_score = $player1Score;
            $current->player_2_score = $player2Score;
            $current->score_revision = (int) $current->score_revision + 1;
            $current->save();

            $advancement = null;
            if ($current->status !== 'completed') {
                $advancement = $this->winnerService->finalizeWinnerWithinTransaction(
                    $competition,
                    $current,
                    $winnerId,
                    (int) $user->getKey(),
                );
                $current = $advancement['match'];
            }

            $current = $current->fresh();
            MatchScoringSubmission::query()->create([
                'match_id' => $current->getKey(),
                'match_scoring_access_id' => null,
                'actor_user_id' => $user->getKey(),
                'idempotency_scope' => $idempotencyScope,
                'idempotency_key' => $idempotencyKey,
                'action_type' => 'organizer_match_score',
                'previous_player_1_score' => $previousScore[0],
                'previous_player_2_score' => $previousScore[1],
                'new_player_1_score' => $player1Score,
                'new_player_2_score' => $player2Score,
                'score_revision' => (int) $current->score_revision,
                'adjustments' => [$action],
                'created_at' => now('UTC'),
            ]);

            return [
                'match' => $current,
                'idempotent_replay' => false,
                'advancement' => $advancement,
                'was_live' => $wasLive,
                'was_public' => $wasPublic,
            ];
        }, 3);

        if (! $result['idempotent_replay']) {
            $this->broadcastCommittedScore($result['match'], $result['was_live'], $result['was_public']);
        }

        return $result;
    }

    private function assertCanSetScoreAfterMatchCompletion(Competition $competition): void
    {
        $subscriptions = Subscription::query()
            ->where('organizer_id', $competition->organizer_id)
            ->effective()
            ->lockForUpdate()
            ->get();

        if ($subscriptions->count() > 1) {
            throw ValidationException::withMessages([
                'subscription' => 'Multiple effective subscriptions require administrator resolution.',
            ]);
        }

        if ($subscriptions->first()?->is_set_score_after_match_completed !== true) {
            throw new AuthorizationException(
                'The effective subscription does not allow setting a score after match completion.',
            );
        }
    }

    /** Complete one shared Pool rack through the scoring capability, without Organizer credentials. */
    public function completeSharedUnit(MatchScoringAccess $access, string $providedTokenHash, array $payload): array
    {
        $winnerId = (int) $payload['winner_id'];
        $finishType = (string) $payload['finish_type'];
        $expectedRevision = (int) $payload['expected_score_revision'];

        $result = DB::transaction(function () use ($access, $providedTokenHash, $payload, $winnerId, $finishType, $expectedRevision): array {
            $initialAccess = MatchScoringAccess::query()->whereKey($access->getKey())->first();
            if (! $initialAccess) return ['gone' => true];

            $matchId = $initialAccess->match_id;
            $competitionId = CompetitionMatch::query()->whereKey($matchId)->value('competition_id');
            $competition = Competition::query()->whereKey($competitionId)->lockForUpdate()->firstOrFail();
            $match = $competition->matches()->whereKey($matchId)->lockForUpdate()->firstOrFail();
            $lockedAccess = MatchScoringAccess::query()->whereKey($initialAccess->id)->lockForUpdate()->firstOrFail();
            if (! hash_equals((string) $lockedAccess->token_hash, $providedTokenHash)) return ['gone' => true];

            $idempotencyScope = 'access:'.$lockedAccess->id;
            $stored = MatchScoringSubmission::query()
                ->where('match_id', $match->id)
                ->where('idempotency_scope', $idempotencyScope)
                ->where('idempotency_key', $payload['idempotency_key'])
                ->lockForUpdate()
                ->first();
            if ($stored) {
                $storedAction = collect($stored->adjustments ?? [])->first();
                if ($stored->action_type !== 'shared_finish_completion'
                    || ! is_array($storedAction)
                    || ($storedAction['action'] ?? null) !== 'complete_unit'
                    || (int) ($storedAction['winner_id'] ?? 0) !== $winnerId
                    || (string) ($storedAction['finish_type'] ?? '') !== $finishType
                    || (int) ($storedAction['expected_score_revision'] ?? -1) !== $expectedRevision) {
                    throw new ConflictHttpException('This idempotency_key was already used with a different scoring action.');
                }

                $completedUnit = MatchDetail::query()->where('match_id', $match->id)
                    ->whereKey((int) ($storedAction['match_detail_id'] ?? 0))->first();
                if (! $completedUnit) throw new ConflictHttpException('The committed rack completion could not be recovered.');

                return [
                    'idempotent_replay' => true,
                    'match' => $match->fresh(),
                    'completed_unit' => $completedUnit,
                    'current_unit' => $match->matchDetails()->where('status', 'in_progress')->lockForUpdate()->first(),
                ];
            }

            if ($lockedAccess->revoked_at !== null || $match->status === 'completed') {
                if ($match->status === 'completed' && $lockedAccess->revoked_at === null) {
                    $lockedAccess->revoked_at = now('UTC');
                    $lockedAccess->save();
                }
                return ['gone' => true];
            }

            $this->assertSharedScoringMatch($competition, $match);
            if ((int) $match->score_revision !== $expectedRevision) {
                throw new ConflictHttpException('Score revision is stale. Reload the authoritative match scoring state before submitting.');
            }

            $unit = $match->matchDetails()->where('status', 'in_progress')->lockForUpdate()->first();
            if (! $unit) $unit = $this->startNextUnitWithinTransaction($competition, $match);

            $previousScore = [(int) $match->player_1_score, (int) $match->player_2_score];
            $wasLive = $match->status === 'in_progress';
            $wasPublic = $competition->status === 'published' && $competition->visibility === 'public';
            $performerUserId = Player::query()->whereKey($winnerId)->value('user_id');
            $completion = $this->completeUnitWithinTransaction(
                $competition,
                $match,
                $unit,
                $winnerId,
                'shared_finish_classification',
                $performerUserId === null ? null : (int) $performerUserId,
                $finishType,
            );
            $match = $completion['match'];
            $currentUnit = $match->status === 'in_progress'
                ? $this->startNextUnitWithinTransaction($competition, $match)
                : null;
            $match = $match->fresh();

            MatchScoringSubmission::query()->create([
                'match_id' => $match->id,
                'match_scoring_access_id' => $lockedAccess->id,
                'actor_user_id' => $performerUserId,
                'idempotency_scope' => $idempotencyScope,
                'idempotency_key' => $payload['idempotency_key'],
                'action_type' => 'shared_finish_completion',
                'previous_player_1_score' => $previousScore[0],
                'previous_player_2_score' => $previousScore[1],
                'new_player_1_score' => (int) $match->player_1_score,
                'new_player_2_score' => (int) $match->player_2_score,
                'score_revision' => (int) $match->score_revision,
                'adjustments' => [[
                    'action' => 'complete_unit',
                    'winner_id' => $winnerId,
                    'finish_type' => $finishType,
                    'expected_score_revision' => $expectedRevision,
                    'match_detail_id' => (int) $completion['completed_unit']->id,
                ]],
                'created_at' => now('UTC'),
            ]);

            return [
                'idempotent_replay' => false,
                'match' => $match,
                'completed_unit' => $completion['completed_unit'],
                'current_unit' => $currentUnit,
                'was_live' => $wasLive,
                'was_public' => $wasPublic,
            ];
        }, 3);

        if ($result['gone'] ?? false) {
            abort(410, 'This shared scoring link has been revoked or the match is complete.');
        }

        $match = $result['match'];
        if (! $result['idempotent_replay']) {
            $this->broadcastCommittedScore($match, (bool) $result['was_live'], (bool) $result['was_public']);
        }

        return [
            'match_id' => (int) $match->id,
            'status' => $match->status,
            'score' => [
                'player_1' => (int) $match->player_1_score,
                'player_2' => (int) $match->player_2_score,
            ],
            'score_revision' => (int) $match->score_revision,
            'winner_id' => $match->winner_id ? (int) $match->winner_id : null,
            'completed_unit' => $this->sharedUnitSummary($result['completed_unit']),
            'current_unit' => $this->sharedUnitSummary($result['current_unit']),
            'current_breaker_player_id' => $result['current_unit']?->breaker_player_id
                ? (int) $result['current_unit']->breaker_player_id : null,
            'next_breaker_player_id' => null,
            'idempotent_replay' => (bool) $result['idempotent_replay'],
        ];
    }

    private function sharedUnitSummary(?MatchDetail $unit): ?array
    {
        if (! $unit) return null;

        return [
            'id' => (int) $unit->id,
            'unit_number' => (int) $unit->unit_number,
            'unit_type' => $unit->unit_type,
            'status' => $unit->status,
            'breaker_player_id' => $unit->breaker_player_id ? (int) $unit->breaker_player_id : null,
            'winner_id' => $unit->winner_id ? (int) $unit->winner_id : null,
            'finish_type' => $unit->finish_type,
        ];
    }

    private function assertSharedScoringMatch(Competition $competition, CompetitionMatch $match): void
    {
        if ($match->status !== 'in_progress' || $match->winner_id !== null) {
            throw ValidationException::withMessages(['match' => 'The match is not currently available for scoring.']);
        }
        $this->assertBreakFormat($competition);
        $this->winConditions->calculate($competition);
        $profile = $this->disciplineProfile($competition);
        if (in_array($profile['mode'] ?? null, ['point_based', 'timed_frame'], true)
            || ($profile['result_entry'] ?? null) === 'manual_unit_points') {
            throw ValidationException::withMessages(['competition' => 'Shared quick scoring is not available for point-target, timed, or point-scored unit profiles. Use the Organizer scoring screen to enter a result.']);
        }
        $expectedType = $profile['unit_type'] ?? null;
        if (! $expectedType) {
            throw ValidationException::withMessages(['competition' => 'Shared scoring supports Pool racks and Snooker frames only.']);
        }
        if ($match->is_player_2_bye || ! $match->player_1_id || ! $match->player_2_id) {
            throw ValidationException::withMessages(['match' => 'A shared scoring change requires two assigned match participants.']);
        }
        $activeUnits = $match->matchDetails()->where('status', 'in_progress')->lockForUpdate()->get();
        if ($activeUnits->count() > 1 || $activeUnits->contains(fn ($unit) => $unit->unit_type !== $expectedType)) {
            throw ValidationException::withMessages(['unit' => 'The current scoring unit is inconsistent with this match game type.']);
        }
    }

    /** Validate the whole draft before the first write, including any final rack/frame. */
    private function validateAdjustmentSequence(Competition $competition, CompetitionMatch $match, array $adjustments): void
    {
        $config = $this->winConditions->calculate($competition);
        $units = $match->matchDetails()->orderBy('unit_number')->orderBy('id')->lockForUpdate()->get();
        $activeUnit = $units->firstWhere('status', 'in_progress');
        $activeUnitNumber = $activeUnit ? (int) $activeUnit->unit_number : null;
        $maxUnitNumber = (int) $units->max('unit_number');
        $completed = $units->filter(fn ($unit) => $unit->status === 'completed' && $unit->voided_at === null)->values();
        $p1 = $completed->where('winner_id', $match->player_1_id)->count();
        $p2 = $completed->where('winner_id', $match->player_2_id)->count();
        if ($p1 !== (int) $match->player_1_score || $p2 !== (int) $match->player_2_score) {
            throw ValidationException::withMessages(['match' => 'The stored match score does not match its completed unit history.']);
        }
        if ($p1 >= $config['winning_target'] || $p2 >= $config['winning_target']) {
            throw ValidationException::withMessages(['match' => 'The match has already reached its winning target.']);
        }

        $winners = $completed->map(fn ($unit) => [
            'player_id' => (int) $unit->winner_id,
            'unit_number' => (int) $unit->unit_number,
            'id' => (int) $unit->id,
        ])->values()->all();
        foreach ($adjustments as $index => $adjustment) {
            $playerId = $adjustment['player_id'];
            if (! in_array($playerId, [(int) $match->player_1_id, (int) $match->player_2_id], true)) {
                throw ValidationException::withMessages(['adjustments' => 'Every adjustment must target one of this match’s two participants.']);
            }

            if ($adjustment['action'] === 'plus') {
                if ($activeUnitNumber === null && count($winners) === 0) {
                    throw ValidationException::withMessages(['unit' => 'Start the match through the Organizer scoring flow before using shared scoring.']);
                }
                if (count($winners) >= $config['maximum_units']) {
                    throw ValidationException::withMessages(['unit' => 'The competition maximum number of units has been reached.']);
                }
                $unitNumber = $activeUnitNumber ?? ++$maxUnitNumber;
                $winners[] = ['player_id' => $playerId, 'unit_number' => $unitNumber, 'id' => PHP_INT_MAX];
                $activeUnitNumber = null;
            } else {
                $targetIndex = null;
                for ($winnerIndex = count($winners) - 1; $winnerIndex >= 0; $winnerIndex--) {
                    if ($winners[$winnerIndex]['player_id'] === $playerId) {
                        $targetIndex = $winnerIndex;
                        break;
                    }
                }
                if ($targetIndex === null) {
                    throw ValidationException::withMessages(['adjustments' => 'This player has no credited completed unit wins left to remove in this match.']);
                }

                $target = $winners[$targetIndex];
                $hasLaterCompletedUnit = collect($winners)->contains(fn (array $winner) =>
                    $winner['unit_number'] > $target['unit_number']
                    || ($winner['unit_number'] === $target['unit_number'] && $winner['id'] > $target['id'])
                );
                $hasLaterActiveUnit = $activeUnitNumber !== null && $activeUnitNumber > $target['unit_number'];
                array_splice($winners, $targetIndex, 1);

                if (! $hasLaterCompletedUnit && ! $hasLaterActiveUnit) {
                    $activeUnitNumber = $target['unit_number'];
                }
            }

            $p1 = count(array_filter($winners, fn ($winner) => $winner['player_id'] === (int) $match->player_1_id));
            $p2 = count($winners) - $p1;
            $targetReached = $p1 >= $config['winning_target'] || $p2 >= $config['winning_target'];
            if ($targetReached && $index !== array_key_last($adjustments)) {
                throw ValidationException::withMessages(['adjustments' => 'No adjustment may follow the one that completes the match.']);
            }
        }
    }

    /** Remove the selected player's latest credited win while retaining its unit and shot history. */
    private function correctLatestPlayerWinWithinTransaction(CompetitionMatch $match, int $playerId): array
    {
        $units = $match->matchDetails()->orderBy('unit_number')->orderBy('id')->lockForUpdate()->get();
        $latest = $units
            ->filter(fn ($unit) => $unit->status === 'completed' && $unit->voided_at === null && (int) $unit->winner_id === $playerId)
            ->last();
        if (! $latest) {
            throw ValidationException::withMessages(['adjustments' => 'This player has no credited completed unit wins left to remove in this match.']);
        }

        $previousState = [
            'unit_number' => (int) $latest->unit_number,
            'unit_type' => $latest->unit_type,
            'status' => $latest->status,
            'winner_id' => (int) $latest->winner_id,
            'finish_type' => $latest->finish_type,
            'win_reason' => $latest->win_reason,
            'number_of_units_player_1' => (int) $latest->number_of_units_player_1,
            'number_of_units_player_2' => (int) $latest->number_of_units_player_2,
            'finished_at' => $latest->finished_at?->toISOString(),
            'player_1_points' => $latest->player_1_points,
            'player_2_points' => $latest->player_2_points,
            'shots' => $latest->shots()->orderBy('shot_number')->get()->map(fn ($shot) => [
                'id' => (int) $shot->id,
                'player_id' => (int) $shot->player_id,
                'shot_number' => (int) $shot->shot_number,
                'visit_number' => $shot->visit_number === null ? null : (int) $shot->visit_number,
                'shot_type' => $shot->shot_type,
                'shot_result' => $shot->shot_result,
                'ball_types' => $shot->ball_types,
                'balls_potted' => (int) $shot->balls_potted,
                'points_awarded' => (int) $shot->points_awarded,
                'is_foul' => (bool) $shot->is_foul,
            ])->all(),
        ];

        $hasLaterUnit = $units->contains(fn ($unit) =>
            ((int) $unit->unit_number > (int) $latest->unit_number
                || ((int) $unit->unit_number === (int) $latest->unit_number && (int) $unit->id > (int) $latest->id))
            && ($unit->status === 'in_progress'
                || ($unit->status === 'completed' && $unit->voided_at === null))
        );

        $correctionStatus = $hasLaterUnit ? 'voided' : 'in_progress';
        $latest->status = 'completed';
        $latest->winner_id = null;
        $latest->finish_type = null;
        $latest->win_reason = null;
        if ($hasLaterUnit) {
            $latest->voided_at = now('UTC');
        } else {
            $latest->status = 'in_progress';
            $latest->voided_at = null;
            $latest->finished_at = null;
        }
        $latest->save();

        $player1Score = 0;
        $player2Score = 0;
        foreach ($units as $unit) {
            if ($unit->status === 'completed' && $unit->voided_at === null) {
                if ((int) $unit->winner_id === (int) $match->player_1_id) {
                    $player1Score++;
                } elseif ((int) $unit->winner_id === (int) $match->player_2_id) {
                    $player2Score++;
                }
            }
            $unit->number_of_units_player_1 = $player1Score;
            $unit->number_of_units_player_2 = $player2Score;
            if ($unit->isDirty(['number_of_units_player_1', 'number_of_units_player_2'])) {
                $unit->save();
            }
        }

        $match->player_1_score = $player1Score;
        $match->player_2_score = $player2Score;
        $match->score_revision = (int) $match->score_revision + 1;
        $match->save();

        return [
            'unit' => $latest->fresh(),
            'previous_state' => $previousState,
            'correction_status' => $correctionStatus,
        ];
    }

    private function broadcastCommittedScore(CompetitionMatch $match, bool $wasLive, bool $wasPublic): void
    {
        if (! $wasLive || ! $wasPublic || ! in_array($match->status, ['in_progress', 'completed'], true)) {
            return;
        }
        try {
            MatchScoreUpdated::dispatch($match, $wasLive, $wasPublic);
        } catch (Throwable $exception) {
            // The score transaction has committed; queue/broadcast failures must not fail scoring.
            report($exception);
        }
    }

    private function lockedOwnedMatch(User $user, CompetitionMatch $match): array
    {
        $competition = Competition::query()->whereKey($match->competition_id)->lockForUpdate()->firstOrFail();
        Gate::forUser($user)->authorize('manage', $competition);
        $current = $competition->matches()->whereKey($match->getKey())->lockForUpdate()->firstOrFail();
        return [$competition, $current];
    }

    private function lockedOwnedUnit(User $user, CompetitionMatch $match, MatchDetail $unit): array
    {
        [$competition, $current] = $this->lockedOwnedMatch($user, $match);
        $lockedUnit = $current->matchDetails()->whereKey($unit->getKey())->lockForUpdate()->firstOrFail();
        return [$competition, $current, $lockedUnit];
    }

    private function assertActiveUnit(CompetitionMatch $match, MatchDetail $unit): void
    {
        if ($match->status !== 'in_progress' || $unit->status !== 'in_progress') throw ValidationException::withMessages(['unit' => 'The match and unit must both be in progress.']);
    }

    private function unitType(Competition $competition): string
    {
        return $this->disciplineProfile($competition)['unit_type'] ?? 'game';
    }

    private function supportsRackFinishType(Competition $competition, MatchDetail $unit): bool
    {
        $profile = $this->disciplineProfile($competition);

        return strtolower(trim((string) $competition->game_type)) === 'pool'
            && $unit->unit_type === 'rack'
            && ($profile['mode'] ?? null) === 'rack_based'
            && ($profile['unit_type'] ?? null) === 'rack';
    }

    private function disciplineProfile(Competition $competition): array
    {
        return collect(config('disciplines'))->firstWhere('name', $competition->discipline)['scoring_profile'] ?? [];
    }

    private function assertBreakFormat(Competition $competition): void
    {
        if (!in_array($this->normalizedBreakFormat($competition), ['alternate', 'winner'], true)) throw ValidationException::withMessages(['break_format' => 'The competition must use a supported break format: alterante_break or winner_break.']);
    }

    private function normalizedBreakFormat(Competition $competition): ?string
    {
        return $this->breakSequenceRules->normalize($competition->break_format);
    }

    private function nextBreaker(Competition $competition, CompetitionMatch $match, ?MatchDetail $previous): ?int
    {
        return $previous ? $this->breakSequenceRules->nextBreaker(
            $competition->break_format,
            (int) $match->player_1_id,
            (int) $match->player_2_id,
            $previous->breaker_player_id === null ? null : (int) $previous->breaker_player_id,
            $previous->winner_id === null ? null : (int) $previous->winner_id,
        ) : null;
    }

    private function isTargetReached(CompetitionMatch $match, int $target): bool
    {
        return (int) $match->player_1_score >= $target || (int) $match->player_2_score >= $target;
    }
}
