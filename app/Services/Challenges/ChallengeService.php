<?php

namespace App\Services\Challenges;

use App\Events\ChallengeDeleted;
use App\Events\ChallengeScoreUpdated;
use App\Models\Challenge;
use App\Models\ChallengeMatch;
use App\Models\ChallengeScoringAccess;
use App\Models\ChallengeScoringSubmission;
use App\Models\ChallengeShot;
use App\Models\Player\Player;
use App\Models\User;
use App\Services\Matches\BreakSequenceRules;
use App\Services\Matches\DisciplineScoringRules;
use App\Services\Matches\WinConditionService;
use App\Services\Notifications\DatabaseNotificationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class ChallengeService
{
    public function __construct(
        private readonly WinConditionService $winConditions,
        private readonly DisciplineScoringRules $scoringRules,
        private readonly BreakSequenceRules $breakSequenceRules,
        private readonly DatabaseNotificationService $notifications,
        private readonly ChallengeScoringAccessService $scoringAccess,
    ) {}

    public function list(array $filters): LengthAwarePaginator
    {
        $query = Challenge::query()->with(['player1.user:id,name', 'player1.country:id,name,iso2,flag_emoji', 'player2.user:id,name', 'player2.country:id,name,iso2,flag_emoji']);
        $query->whereHas('player1', fn ($players) => $players->where('is_placeholder', false)->whereHas('user', fn ($users) => $users->where('is_placeholder', false)))
            ->whereHas('player2', fn ($players) => $players->where('is_placeholder', false)->whereHas('user', fn ($users) => $users->where('is_placeholder', false)));
        if (! empty($filters['status'])) $query->where('challenge_statuses', $filters['status']);
        if (! empty($filters['discipline'])) $query->where('discipline', $filters['discipline']);
        if (! empty($filters['player_id'])) $query->where(fn ($q) => $q->where('player_1_id', $filters['player_id'])->orWhere('player_2_id', $filters['player_id']));

        return $query
            ->orderByRaw("CASE WHEN challenge_statuses = 'in_progress' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')->paginate((int) ($filters['per_page'] ?? 20));
    }

    public function summary(Challenge $challenge, ?User $viewer = null): array
    {
        $challenge->loadMissing(['player1.user:id,name', 'player1.country:id,name,iso2,flag_emoji', 'player2.user:id,name', 'player2.country:id,name,iso2,flag_emoji', 'winner.user:id,name']);
        $config = $this->configuration($challenge);
        return [
            'id' => (int) $challenge->id,
            'creator_user_id' => (int) $challenge->creator_user_id,
            'can_manage' => $viewer !== null && (int) $challenge->creator_user_id === (int) $viewer->id && $challenge->challenge_statuses === 'in_progress',
            'player_1_id' => (int) $challenge->player_1_id, 'player_1' => $this->playerData($challenge->player1),
            'player_2_id' => (int) $challenge->player_2_id, 'player_2' => $this->playerData($challenge->player2),
            'discipline' => $challenge->discipline, 'ruleset' => $this->discipline($challenge)['ruleset'] ?? null,
            'scoring_profile' => $config['scoring_profile'],
            'win_condition_type' => $challenge->win_condition_type, 'best_of' => $challenge->best_of,
            'race_to' => $challenge->race_to, 'winning_target' => $config['winning_target'],
            'maximum_units' => $config['maximum_units'], 'break_format' => $challenge->break_format,
            'challenge_statuses' => $challenge->challenge_statuses,
            'player_1_score' => (int) $challenge->player_1_score, 'player_2_score' => (int) $challenge->player_2_score,
            'score_revision' => (int) $challenge->score_revision,
            'winner_id' => $challenge->winner_id ? (int) $challenge->winner_id : null,
            'winner' => $challenge->winner ? $this->playerData($challenge->winner) : null,
            'started_at' => $challenge->started_at, 'completed_at' => $challenge->completed_at,
            'cancelled_at' => $challenge->cancelled_at, 'created_at' => $challenge->created_at,
            'updated_at' => $challenge->updated_at,
        ];
    }

    public function mine(User $user, array $filters): LengthAwarePaginator
    {
        $playerId = $user->player()->value('id');
        $query = Challenge::query()->with(['player1.user:id,name', 'player2.user:id,name'])
            ->whereHas('player1', fn ($players) => $players->where('is_placeholder', false)->whereHas('user', fn ($users) => $users->where('is_placeholder', false)))
            ->whereHas('player2', fn ($players) => $players->where('is_placeholder', false)->whereHas('user', fn ($users) => $users->where('is_placeholder', false)))
            ->where(fn ($q) => $q->where('creator_user_id', $user->id)
                ->orWhere('player_1_id', $playerId ?? -1)->orWhere('player_2_id', $playerId ?? -1));
        if (! empty($filters['status'])) $query->where('challenge_statuses', $filters['status']);

        return $query->orderByRaw("CASE WHEN challenge_statuses = 'in_progress' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')->paginate((int) ($filters['per_page'] ?? 20));
    }

    public function create(User $user, array $data): array
    {
        $payloadHash = $this->hashPayload('create', null, $data);
        $result = DB::transaction(function () use ($user, $data, $payloadHash): array {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $stored = ChallengeScoringSubmission::query()->where('actor_user_id', $user->id)
                ->where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
            if ($stored) {
                if ($stored->action_type !== 'create' || ! hash_equals($stored->payload_hash, $payloadHash)) {
                    throw new ConflictHttpException('This idempotency_key was already used with a different request payload.');
                }
                $challenge = Challenge::query()->with(['player1.user:id,name', 'player2.user:id,name'])->findOrFail($stored->challenge_id);
                return ['challenge' => $challenge, 'replay' => true];
            }

            $player1 = $user->player()->first();
            if (! $player1 || $player1->trashed() || $player1->is_placeholder || $player1->admin_blocked || $user->is_placeholder) {
                throw ValidationException::withMessages(['player_profile' => 'An active, unblocked Player Profile is required to create a Challenge.']);
            }
            $player2 = Player::query()->whereKey($data['player_2_id'])->where('admin_blocked', false)
                ->where('is_placeholder', false)
                ->whereHas('user', fn ($query) => $query->where('status', 'ACTIVE')->where('is_placeholder', false))->first();
            if (! $player2) throw ValidationException::withMessages(['player_2_id' => 'Player 2 must be an active, unblocked registered player.']);
            if ((int) $player1->id === (int) $player2->id) throw ValidationException::withMessages(['player_2_id' => 'Player 1 and Player 2 must be different players.']);

            $discipline = collect(config('disciplines'))->firstWhere('name', $data['discipline']);
            $profile = $discipline['scoring_profile'] ?? null;
            if (! $discipline || ! $this->isSupportedProfile($profile)) {
                throw ValidationException::withMessages(['discipline' => 'This discipline is not available for Challenges V1.']);
            }
            $options = $data['scoring_options'] ?? [];
            $allowedOptions = match ($discipline['name']) {
                'One Pocket' => ['unit_target'],
                'Bank Pool' => ['unit_target', 'rack_variant'],
                default => [],
            };
            if (array_diff(array_keys($options), $allowedOptions) !== []) throw ValidationException::withMessages(['scoring_options' => 'These scoring options are not supported for the selected discipline.']);
            $profile = $this->winConditions->applyScoringOptions($profile, $options);
            $this->winConditions->calculateFor($data['win_condition_type'], $data['best_of'] ?? null, $data['race_to'] ?? null, $profile, 'win_condition_type');
            $format = $this->breakSequenceRules->storedFormat($data['break_format']);
            if (! $format) throw ValidationException::withMessages(['break_format' => 'Use winner_break or alternate_break.']);

            $challenge = Challenge::query()->create([
                'creator_user_id' => $user->id,
                'player_1_id' => $player1->id,
                'player_2_id' => $player2->id,
                'discipline' => $discipline['name'],
                'win_condition_type' => $data['win_condition_type'],
                'best_of' => $data['win_condition_type'] === 'best_of' ? (int) $data['best_of'] : null,
                'race_to' => $data['win_condition_type'] === 'race_to' ? (int) $data['race_to'] : null,
                'break_format' => $format,
                'scoring_options' => $options ?: null,
                'challenge_statuses' => 'in_progress',
                'player_1_score' => 0,
                'player_2_score' => 0,
                'score_revision' => 0,
                'started_at' => now('UTC'),
            ]);
            ChallengeScoringSubmission::query()->create([
                'challenge_id' => $challenge->id, 'actor_user_id' => $user->id,
                'idempotency_key' => $data['idempotency_key'], 'action_type' => 'create',
                'payload_hash' => $payloadHash, 'result_payload' => ['challenge_id' => $challenge->id],
            ]);
            return ['challenge' => $challenge->load(['player1.user:id,name', 'player2.user:id,name']), 'replay' => false];
        }, 3);

        if (! $result['replay']) {
            $challengeId = (int) $result['challenge']->id;
            $recipientId = (int) ($result['challenge']->player2?->user_id ?? 0);
            DB::afterCommit(function () use ($challengeId, $recipientId, $user): void {
                $this->broadcast($challengeId);
                if ($recipientId > 0) {
                    $this->notifySafely([$recipientId], 'challenge.created', 'New Challenge',
                        'A new Challenge is now in progress.', 'تحدٍ جديد', 'يوجد تحدٍ جديد قيد اللعب.',
                        'challenge', $challengeId, 'challenge:'.$challengeId.':created');
                }
            });
        }

        return ['challenge' => $result['challenge'], 'idempotent_replay' => $result['replay']];
    }

    public function state(Challenge $challenge, ?User $viewer = null, bool $sharedScorer = false): array
    {
        $challenge->loadMissing([
            'player1.user:id,name', 'player1.country:id,name,iso2,flag_emoji',
            'player2.user:id,name', 'player2.country:id,name,iso2,flag_emoji',
            'winner.user:id,name', 'units' => fn ($query) => $query->orderBy('unit_number'),
            'units.breaker', 'units.winner', 'units.shots' => fn ($query) => $query->orderBy('shot_number'),
        ]);
        $profile = $this->profile($challenge);
        $config = $this->winConditions->calculateFor($challenge->win_condition_type, $challenge->best_of, $challenge->race_to, $profile, 'challenge');
        $units = $challenge->units;
        $current = $units->firstWhere('status', 'in_progress');
        $history = $units->filter(fn (ChallengeMatch $unit) => $unit->status === 'completed' && $unit->voided_at === null)->values();
        $canManage = $viewer !== null && (int) $challenge->creator_user_id === (int) $viewer->id
            && $challenge->challenge_statuses === 'in_progress';
        $canScore = $challenge->challenge_statuses === 'in_progress' && ($canManage || $sharedScorer);

        return [
            'challenge' => [
                'id' => (int) $challenge->id,
                'creator_user_id' => (int) $challenge->creator_user_id,
                'can_manage' => $canManage,
                'player_1_id' => (int) $challenge->player_1_id,
                'player_1' => $this->playerData($challenge->player1),
                'player_2_id' => (int) $challenge->player_2_id,
                'player_2' => $this->playerData($challenge->player2),
                'discipline' => $challenge->discipline,
                'ruleset' => $this->discipline($challenge)['ruleset'] ?? null,
                'scoring_profile' => $profile,
                'win_condition_type' => $challenge->win_condition_type,
                'best_of' => $challenge->best_of,
                'race_to' => $challenge->race_to,
                'winning_target' => $config['winning_target'],
                'maximum_units' => $config['maximum_units'],
                'break_format' => $challenge->break_format,
                'challenge_statuses' => $challenge->challenge_statuses,
                'player_1_score' => (int) $challenge->player_1_score,
                'player_2_score' => (int) $challenge->player_2_score,
                'score_revision' => (int) $challenge->score_revision,
                'winner_id' => $challenge->winner_id ? (int) $challenge->winner_id : null,
                'winner' => $challenge->winner ? $this->playerData($challenge->winner) : null,
                'started_at' => $challenge->started_at,
                'completed_at' => $challenge->completed_at,
                'cancelled_at' => $challenge->cancelled_at,
                'created_at' => $challenge->created_at,
                'updated_at' => $challenge->updated_at,
            ],
            'scoring_mode' => $config['mode'],
            'scoring_profile' => $profile,
            'winning_target' => $config['winning_target'],
            'maximum_units' => $config['maximum_units'],
            'completed_units_count' => $history->count(),
            'current_unit_number' => $current?->unit_number,
            'current_unit' => $current ? $this->unitData($current, true) : null,
            'history' => $units->map(fn (ChallengeMatch $unit) => $this->unitData($unit, true))->values()->all(),
            'can_start_unit' => $canScore && ! $current && $history->count() < $config['maximum_units']
                && (int) $challenge->player_1_score < $config['winning_target']
                && (int) $challenge->player_2_score < $config['winning_target'],
            'can_record_shot' => $canScore && $current !== null,
            'can_complete_unit' => $canScore && $current !== null,
        ];
    }

    public function scoringState(User $user, Challenge $challenge): array
    {
        Gate::forUser($user)->authorize('manage', $challenge);
        return $this->state($challenge, $user);
    }

    public function sharedScoringState(Challenge $challenge, ChallengeScoringAccess $access, string $tokenHash): array
    {
        $result = DB::transaction(function () use ($challenge, $access, $tokenHash): ?array {
            $locked = Challenge::query()->whereKey($challenge->id)->lockForUpdate()->firstOrFail();
            if (! $this->scoringAccess->lockUsableAccess($locked, $access, $tokenHash)) return null;
            return $this->state($locked, null, true);
        }, 3);

        if ($result === null) abort(410, 'This Challenge scoring link has been revoked or the Challenge has ended.');
        return $result;
    }

    public function startUnit(User|ChallengeScoringAccess $user, Challenge $challenge, array $data, ?string $tokenHash = null): array
    {
        return $this->mutate($user, $challenge, 'start_unit', $data, $tokenHash, function (Challenge $locked) use ($data): array {
            $this->assertInProgress($locked);
            $config = $this->configuration($locked);
            $units = $locked->units()->orderBy('unit_number')->lockForUpdate()->get();
            if ($units->contains(fn (ChallengeMatch $unit) => $unit->status === 'in_progress')) throw ValidationException::withMessages(['unit' => 'Complete the active unit before starting another.']);
            $completed = $units->filter(fn (ChallengeMatch $unit) => $unit->status === 'completed' && $unit->voided_at === null);
            if ($completed->count() >= $config['maximum_units'] || max((int) $locked->player_1_score, (int) $locked->player_2_score) >= $config['winning_target']) {
                throw ValidationException::withMessages(['unit' => 'The configured winning target or maximum number of units has been reached.']);
            }
            if ($completed->isEmpty()) {
                $breakerId = (int) ($data['breaker_player_id'] ?? 0);
                if (! in_array($breakerId, [(int) $locked->player_1_id, (int) $locked->player_2_id], true)) throw ValidationException::withMessages(['breaker_player_id' => 'Select one of the Challenge participants as the first breaker.']);
            } else {
                $previous = $completed->last();
                $breakerId = $this->nextBreaker($locked, $previous);
                if (! $breakerId) throw ValidationException::withMessages(['break_format' => 'The next breaker could not be determined from the completed unit history.']);
                if (isset($data['breaker_player_id']) && (int) $data['breaker_player_id'] !== $breakerId) throw ValidationException::withMessages(['breaker_player_id' => 'The next breaker is determined by the configured break format.']);
            }
            $unit = $locked->units()->create([
                'unit_number' => ((int) $units->max('unit_number')) + 1,
                'unit_type' => $config['unit_type'], 'breaker_player_id' => $breakerId,
                'player_1_points' => 0, 'player_2_points' => 0,
                'status' => 'in_progress', 'started_at' => now('UTC'),
            ]);
            return ['unit_id' => (int) $unit->id];
        });
    }

    public function setScore(User|ChallengeScoringAccess $user, Challenge $challenge, ChallengeMatch $unit, array $data, ?string $tokenHash = null): array
    {
        return $this->mutate($user, $challenge, 'set_score', $data, $tokenHash, function (Challenge $locked) use ($unit, $data): array {
            $current = $this->lockedUnit($locked, $unit);
            $this->assertActiveUnit($locked, $current);
            $profile = $this->profile($locked);
            if ($current->unit_type !== 'frame' && ($profile['result_entry'] ?? null) !== 'manual_unit_points') throw ValidationException::withMessages(['unit' => 'Manual point scoring is unavailable for this discipline.']);
            if ($current->shots()->exists()) throw ValidationException::withMessages(['score' => 'Manual scores cannot be changed after shot logging starts.']);
            $current->player_1_points = (int) $data['player_1_points'];
            $current->player_2_points = (int) $data['player_2_points'];
            $current->save();
            return ['unit_id' => (int) $current->id];
        });
    }

    public function recordShot(User|ChallengeScoringAccess $user, Challenge $challenge, ChallengeMatch $unit, array $data, ?string $tokenHash = null): array
    {
        return $this->mutate($user, $challenge, 'record_shot', $data, $tokenHash, function (Challenge $locked) use ($unit, $data): array {
            $current = $this->lockedUnit($locked, $unit);
            $this->assertActiveUnit($locked, $current);
            if (in_array($locked->discipline, ['Straight Pool (14.1 Continuous)', 'One Pocket', 'Bank Pool'], true)) throw ValidationException::withMessages(['shot' => 'This discipline uses manual result entry rather than the generic shot log.']);
            $playerId = (int) $data['player_id'];
            if (! $this->isParticipant($locked, $playerId)) throw ValidationException::withMessages(['player_id' => 'The player must be a Challenge participant.']);
            $balls = array_values($data['ball_types'] ?? []);
            $calculation = $this->scoringRules->calculateShot(
                (string) ($this->discipline($locked)['game_type'] ?? ''),
                (string) $locked->discipline,
                $balls,
                (string) $data['shot_result'],
                array_key_exists('foul_points', $data) ? (int) $data['foul_points'] : null,
            );
            $snooker = $calculation['is_snooker'];
            $foul = $calculation['is_foul'];
            $points = $calculation['points_awarded'];
            if ($snooker) {
                if (! $current->shots()->exists() && ((int) $current->player_1_points > 0 || (int) $current->player_2_points > 0)) throw ValidationException::withMessages(['shot' => 'Detailed shots cannot be added after a manual frame score.']);
            }
            $last = $current->shots()->orderByDesc('shot_number')->lockForUpdate()->first();
            $visit = $last ? (int) $last->visit_number + ((int) $last->player_id === $playerId ? 0 : 1) : 1;
            $shot = $current->shots()->create([
                'idempotency_key' => $data['idempotency_key'], 'player_id' => $playerId,
                'shot_number' => ((int) ($last?->shot_number ?? 0)) + 1, 'visit_number' => $visit,
                'shot_type' => $data['shot_type'], 'shot_result' => $data['shot_result'],
                'ball_types' => $balls, 'balls_potted' => $data['shot_result'] === 'success' ? count($balls) : 0,
                'points_awarded' => $points, 'is_foul' => $foul,
            ]);
            if ($snooker && $points > 0) {
                $credited = $foul ? ((int) $locked->player_1_id === $playerId ? (int) $locked->player_2_id : (int) $locked->player_1_id) : $playerId;
                $column = $credited === (int) $locked->player_1_id ? 'player_1_points' : 'player_2_points';
                $current->{$column} = (int) $current->{$column} + $points;
                $current->save();
            }
            return ['unit_id' => (int) $current->id, 'shot_id' => (int) $shot->id];
        });
    }

    public function undoShot(User|ChallengeScoringAccess $user, Challenge $challenge, ChallengeMatch $unit, array $data, ?string $tokenHash = null): array
    {
        return $this->mutate($user, $challenge, 'undo_shot', $data, $tokenHash, function (Challenge $locked) use ($unit): array {
            $current = $this->lockedUnit($locked, $unit);
            $this->assertActiveUnit($locked, $current);
            $shots = $current->shots()->orderBy('shot_number')->lockForUpdate()->get();
            if ($shots->isEmpty()) throw ValidationException::withMessages(['shot' => 'There is no shot to undo.']);
            $snooker = $this->isSnooker($locked);
            if (! $snooker && ((int) $current->player_1_points > 0 || (int) $current->player_2_points > 0)) throw ValidationException::withMessages(['shot' => 'Undo is unsafe because manual points are not reconstructable from the Pool shot log.']);
            $shots->last()->delete();
            if ($snooker) {
                $p1 = $p2 = 0;
                foreach ($current->shots()->orderBy('shot_number')->get() as $shot) {
                    if ((int) $shot->points_awarded === 0) continue;
                    $credited = $shot->is_foul
                        ? ((int) $locked->player_1_id === (int) $shot->player_id ? (int) $locked->player_2_id : (int) $locked->player_1_id)
                        : (int) $shot->player_id;
                    if ($credited === (int) $locked->player_1_id) $p1 += (int) $shot->points_awarded; else $p2 += (int) $shot->points_awarded;
                }
                $current->player_1_points = $p1; $current->player_2_points = $p2; $current->save();
                $visit = 0; $priorPlayer = null;
                foreach ($current->shots()->orderBy('shot_number')->get() as $shot) {
                    if ($priorPlayer !== (int) $shot->player_id) $visit++;
                    $shot->visit_number = $visit; $shot->save(); $priorPlayer = (int) $shot->player_id;
                }
            }
            return ['unit_id' => (int) $current->id];
        });
    }

    public function completeUnit(User|ChallengeScoringAccess $user, Challenge $challenge, ChallengeMatch $unit, array $data, ?string $tokenHash = null): array
    {
        return $this->mutate($user, $challenge, 'complete_unit', $data, $tokenHash, function (Challenge $locked) use ($unit, $data): array {
            $current = $this->lockedUnit($locked, $unit);
            $this->completeWithinTransaction($locked, $current, (int) $data['winner_id'], $data['win_reason'] ?? null, $data['finish_type'] ?? null);
            return ['unit_id' => (int) $current->id];
        });
    }

    public function adjustScore(User|ChallengeScoringAccess $user, Challenge $challenge, array $data, ?string $tokenHash = null): array
    {
        return $this->mutate($user, $challenge, 'score_adjustment', $data, $tokenHash, function (Challenge $locked) use ($data): array {
            $this->assertInProgress($locked);
            $adjustment = $data['adjustments'][0];
            $playerId = (int) $adjustment['player_id'];
            if (! $this->isParticipant($locked, $playerId)) throw ValidationException::withMessages(['adjustments' => 'The adjustment must target a Challenge participant.']);
            if ($adjustment['action'] === 'plus') {
                $unit = $locked->units()->where('status', 'in_progress')->lockForUpdate()->first();
                if (! $unit) {
                    $units = $locked->units()->orderBy('unit_number')->lockForUpdate()->get();
                    $completed = $units->filter(fn (ChallengeMatch $item) => $item->status === 'completed' && $item->voided_at === null);
                    if ($completed->isEmpty()) throw ValidationException::withMessages(['unit' => 'Start the first scoring unit before applying a score adjustment.']);
                    $config = $this->configuration($locked);
                    $previous = $completed->last();
                    $unit = $locked->units()->create([
                        'unit_number' => ((int) $units->max('unit_number')) + 1,
                        'unit_type' => $config['unit_type'], 'breaker_player_id' => $this->nextBreaker($locked, $previous),
                        'player_1_points' => 0, 'player_2_points' => 0, 'status' => 'in_progress', 'started_at' => now('UTC'),
                    ]);
                }
                $this->completeWithinTransaction($locked, $unit, $playerId, 'score_adjustment', null);
                return ['unit_id' => (int) $unit->id, 'action' => 'plus'];
            }

            $units = $locked->units()->orderBy('unit_number')->orderBy('id')->lockForUpdate()->get();
            $latest = $units->filter(fn (ChallengeMatch $item) => $item->status === 'completed' && $item->voided_at === null && (int) $item->winner_id === $playerId)->last();
            if (! $latest) throw ValidationException::withMessages(['adjustments' => 'This player has no credited completed unit wins left to remove.']);
            $previous = [
                'winner_id' => (int) $latest->winner_id, 'player_1_points' => $latest->player_1_points,
                'player_2_points' => $latest->player_2_points, 'finish_type' => $latest->finish_type,
                'win_reason' => $latest->win_reason,
                'shots' => $latest->shots()->orderBy('shot_number')->get()->map(fn (ChallengeShot $shot) => [
                    'id' => (int) $shot->id, 'player_id' => (int) $shot->player_id,
                    'shot_number' => (int) $shot->shot_number, 'visit_number' => $shot->visit_number,
                    'shot_type' => $shot->shot_type, 'shot_result' => $shot->shot_result,
                    'ball_types' => $shot->ball_types, 'balls_potted' => (int) $shot->balls_potted,
                    'points_awarded' => (int) $shot->points_awarded, 'is_foul' => (bool) $shot->is_foul,
                ])->all(),
            ];
            $hasLater = $units->contains(fn (ChallengeMatch $item) => (int) $item->unit_number > (int) $latest->unit_number
                && ($item->status === 'in_progress' || ($item->status === 'completed' && $item->voided_at === null)));
            $latest->winner_id = null; $latest->finish_type = null; $latest->win_reason = null;
            if ($hasLater) $latest->voided_at = now('UTC');
            else { $latest->status = 'in_progress'; $latest->voided_at = null; $latest->finished_at = null; }
            $latest->save();
            $this->recalculateScores($locked, $units);
            return ['unit_id' => (int) $latest->id, 'correction_status' => $hasLater ? 'voided' : 'reopened', 'previous_state' => $previous];
        });
    }

    public function cancel(User $user, Challenge $challenge, array $data): array
    {
        return $this->mutate($user, $challenge, 'cancel', $data, null, function (Challenge $locked): array {
            $this->assertInProgress($locked);
            $locked->challenge_statuses = 'cancelled';
            $locked->cancelled_at = now('UTC');
            return ['cancelled' => true];
        });
    }

    public function delete(User $user, Challenge $challenge): void
    {
        DB::transaction(function () use ($user, $challenge): void {
            $locked = Challenge::withTrashed()->whereKey($challenge->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->trashed(), 404);
            Gate::forUser($user)->authorize('manage', $locked);

            $challengeId = (int) $locked->id;
            $locked->delete();

            DB::afterCommit(fn () => $this->broadcastDeletionSafely($challengeId));
        }, 3);
    }

    private function mutate(User|ChallengeScoringAccess $actor, Challenge $challenge, string $action, array $data, ?string $tokenHash, callable $operation): array
    {
        $hash = $this->hashPayload($action, (int) $challenge->id, $data);
        $result = DB::transaction(function () use ($actor, $challenge, $action, $data, $operation, $hash, $tokenHash): array {
            $locked = Challenge::withTrashed()->whereKey($challenge->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->trashed(), 404);
            $lockedAccess = null;
            $actorUserId = null;
            $submissionQuery = ChallengeScoringSubmission::query()->where('idempotency_key', $data['idempotency_key']);
            if ($actor instanceof User) {
                Gate::forUser($actor)->authorize('manage', $locked);
                $creatorPlayer = $actor->player()->first();
                abort_unless($creatorPlayer && ! $creatorPlayer->admin_blocked, 403, 'Player management access is blocked or the Player Profile is unavailable.');
                $actorUserId = (int) $actor->id;
                $submissionQuery->where('actor_user_id', $actorUserId)->whereNull('scoring_access_id');
            } else {
                $lockedAccess = $this->scoringAccess->lockUsableAccess($locked, $actor, (string) $tokenHash);
                if (! $lockedAccess) return ['gone' => true];
                $submissionQuery->where('scoring_access_id', $lockedAccess->id);
            }
            $stored = $submissionQuery->lockForUpdate()->first();
            if ($stored) {
                if ($stored->action_type !== $action || (int) $stored->challenge_id !== (int) $locked->id || ! hash_equals($stored->payload_hash, $hash)) {
                    throw new ConflictHttpException('This idempotency_key was already used with a different operation or payload.');
                }
                return ['challenge' => $locked, 'replay' => true, 'result' => $stored->result_payload ?? []];
            }
            if ((int) $locked->score_revision !== (int) $data['expected_score_revision']) throw new ConflictHttpException('Score revision is stale. Fetch the current Challenge scoring state and retry with a new idempotency key.');

            $operationResult = $operation($locked);
            $locked->score_revision = (int) $locked->score_revision + 1;
            $locked->save();
            if ($locked->challenge_statuses !== 'in_progress') {
                $lockedAccess ??= ChallengeScoringAccess::query()->where('challenge_id', $locked->id)->lockForUpdate()->first();
                if ($lockedAccess && $lockedAccess->revoked_at === null) {
                    $lockedAccess->revoked_at = now('UTC');
                    $lockedAccess->save();
                }
            }
            ChallengeScoringSubmission::query()->create([
                'challenge_id' => $locked->id,
                'actor_user_id' => $actorUserId,
                'scoring_access_id' => $lockedAccess?->id,
                'idempotency_key' => $data['idempotency_key'], 'action_type' => $action,
                'expected_score_revision' => $data['expected_score_revision'], 'payload_hash' => $hash,
                'result_payload' => $operationResult,
            ]);
            return ['challenge' => $locked->fresh(), 'replay' => false, 'result' => $operationResult];
        }, 3);

        if ($result['gone'] ?? false) abort(410, 'This Challenge scoring link has been revoked or the Challenge has ended.');

        if (! $result['replay']) {
            $challengeId = (int) $result['challenge']->id;
            $completed = $result['challenge']->challenge_statuses === 'completed';
            DB::afterCommit(function () use ($challengeId, $completed, $result): void {
                $this->broadcast($challengeId);
                if ($completed) {
                    $challenge = Challenge::query()->with(['player1.user:id', 'player2.user:id'])->find($challengeId);
                    $ids = [$challenge?->player1?->user_id, $challenge?->player2?->user_id];
                    $this->notifySafely($ids, 'challenge.completed', 'Challenge Completed',
                        'The Challenge has been completed.', 'انتهى التحدي', 'تم إنهاء التحدي.',
                        'challenge', $challengeId, 'challenge:'.$challengeId.':completed');
                }
            });
        }

        return [
            'state' => $this->state(
                $result['challenge']->fresh(),
                $actor instanceof User ? $actor : null,
                $actor instanceof ChallengeScoringAccess,
            ),
            'idempotent_replay' => (bool) $result['replay'],
            'result' => $result['result'],
        ];
    }

    private function completeWithinTransaction(Challenge $challenge, ChallengeMatch $unit, int $winnerId, ?string $reason, ?string $finishType): void
    {
        $this->assertActiveUnit($challenge, $unit);
        if (! $this->isParticipant($challenge, $winnerId)) throw ValidationException::withMessages(['winner_id' => 'The winner must be a Challenge participant.']);
        $config = $this->configuration($challenge);
        $completedBefore = $challenge->units()->where('status', 'completed')->whereNull('voided_at')->count();
        if ($completedBefore + 1 > $config['maximum_units']) throw ValidationException::withMessages(['unit' => 'Completing this unit would exceed the configured maximum number of units.']);
        $profile = $config['scoring_profile'];
        if ($finishType !== null) {
            if (! in_array($finishType, ['break_and_run', 'runout'], true)
                || ! (($profile['mode'] ?? null) === 'rack_based' && ($profile['unit_type'] ?? null) === 'rack' && strtolower((string) ($this->discipline($challenge)['game_type'] ?? '')) === 'pool')) {
                throw ValidationException::withMessages(['finish_type' => 'Break & Run and Runout are only available for Pool racks.']);
            }
            if ($finishType === 'break_and_run' && (int) $unit->breaker_player_id !== $winnerId) throw ValidationException::withMessages(['finish_type' => 'A Break & Run winner must be the recorded breaker.']);
        }

        if (($profile['result_entry'] ?? null) === 'manual_unit_points') {
            $this->scoringRules->assertManualUnitWinner(
                (int) ($unit->player_1_points ?? 0), (int) ($unit->player_2_points ?? 0),
                (int) $challenge->player_1_id, (int) $challenge->player_2_id, $winnerId,
                (int) ($profile['unit_target'] ?? 0),
            );
        } elseif (($profile['mode'] ?? null) === 'frame_based'
            && in_array($challenge->discipline, ['6-Red Snooker', '10-Red Snooker'], true)
            && max((int) ($unit->player_1_points ?? 0), (int) ($unit->player_2_points ?? 0)) > 0) {
            $this->scoringRules->assertEnteredFrameWinner(
                $unit->player_1_points === null ? null : (int) $unit->player_1_points,
                $unit->player_2_points === null ? null : (int) $unit->player_2_points,
                (int) $challenge->player_1_id, (int) $challenge->player_2_id, $winnerId,
            );
        }

        $unit->winner_id = $winnerId; $unit->finish_type = $finishType; $unit->voided_at = null;
        $unit->win_reason = $reason; $unit->status = 'completed'; $unit->finished_at = now('UTC'); $unit->save();
        $units = $challenge->units()->orderBy('unit_number')->lockForUpdate()->get();
        $this->recalculateScores($challenge, $units);
        $config = $this->configuration($challenge);
        if ((int) $challenge->player_1_score >= $config['winning_target'] || (int) $challenge->player_2_score >= $config['winning_target']) {
            $challenge->winner_id = (int) $challenge->player_1_score >= $config['winning_target'] ? $challenge->player_1_id : $challenge->player_2_id;
            $challenge->challenge_statuses = 'completed';
            $challenge->completed_at = now('UTC');
            $challenge->save();
        }
    }

    private function recalculateScores(Challenge $challenge, $units): void
    {
        $p1 = $p2 = 0;
        foreach ($units as $item) {
            if ($item->status === 'completed' && $item->voided_at === null) {
                if ((int) $item->winner_id === (int) $challenge->player_1_id) $p1++;
                elseif ((int) $item->winner_id === (int) $challenge->player_2_id) $p2++;
            }
            if ((int) $item->number_of_units_player_1 !== $p1 || (int) $item->number_of_units_player_2 !== $p2) {
                $item->number_of_units_player_1 = $p1; $item->number_of_units_player_2 = $p2; $item->save();
            }
        }
        $challenge->player_1_score = $p1; $challenge->player_2_score = $p2;
    }

    private function configuration(Challenge $challenge): array
    {
        $profile = $this->profile($challenge);
        return $this->winConditions->calculateFor($challenge->win_condition_type, $challenge->best_of, $challenge->race_to, $profile, 'challenge');
    }

    private function profile(Challenge $challenge): array
    {
        $profile = $this->discipline($challenge)['scoring_profile'] ?? null;
        return (array) $this->winConditions->applyScoringOptions($profile, $challenge->scoring_options ?? []);
    }
    private function discipline(Challenge $challenge): array { return (array) collect(config('disciplines'))->firstWhere('name', $challenge->discipline); }

    private function isSupportedProfile(?array $profile): bool
    {
        return in_array($profile['mode'] ?? null, ['rack_based', 'frame_based'], true)
            && in_array($profile['unit_type'] ?? null, ['rack', 'frame'], true)
            && ($profile['match_target'] ?? null) === 'race_to_or_best_of';
    }

    private function nextBreaker(Challenge $challenge, ChallengeMatch $previous): ?int
    {
        return $this->breakSequenceRules->nextBreaker(
            $challenge->break_format,
            (int) $challenge->player_1_id,
            (int) $challenge->player_2_id,
            $previous->breaker_player_id === null ? null : (int) $previous->breaker_player_id,
            $previous->winner_id === null ? null : (int) $previous->winner_id,
        );
    }

    private function lockedUnit(Challenge $challenge, ChallengeMatch $unit): ChallengeMatch
    {
        return $challenge->units()->whereKey($unit->id)->lockForUpdate()->firstOrFail();
    }

    private function assertActiveUnit(Challenge $challenge, ChallengeMatch $unit): void
    {
        $this->assertInProgress($challenge);
        if ($unit->status !== 'in_progress') throw ValidationException::withMessages(['unit' => 'The scoring unit must be in progress.']);
    }

    private function assertInProgress(Challenge $challenge): void
    {
        if ($challenge->challenge_statuses !== 'in_progress') throw new ConflictHttpException('Only an in-progress Challenge can be changed.');
    }

    private function isParticipant(Challenge $challenge, int $playerId): bool
    {
        return in_array($playerId, [(int) $challenge->player_1_id, (int) $challenge->player_2_id], true);
    }

    private function isSnooker(Challenge $challenge): bool
    {
        return str_contains(strtolower((string) ($this->discipline($challenge)['game_type'] ?? '').' '.$challenge->discipline), 'snooker');
    }

    private function playerData(?Player $player): ?array
    {
        if (! $player) return null;
        return [
            'id' => (int) $player->id, 'full_name' => $player->full_name,
            'user' => $player->user ? ['id' => (int) $player->user->id, 'name' => $player->user->name] : null,
            'country' => $player->country ? ['id' => $player->country->id, 'name' => $player->country->name, 'iso2' => $player->country->iso2, 'flag_emoji' => $player->country->flag_emoji] : null,
            'image' => $player->image,
        ];
    }

    private function unitData(ChallengeMatch $unit, bool $includeShots): array
    {
        return [
            'id' => (int) $unit->id, 'unit_number' => (int) $unit->unit_number, 'unit_type' => $unit->unit_type,
            'breaker_player_id' => $unit->breaker_player_id ? (int) $unit->breaker_player_id : null,
            'player_1_points' => $unit->player_1_points, 'player_2_points' => $unit->player_2_points,
            'number_of_units_player_1' => (int) $unit->number_of_units_player_1,
            'number_of_units_player_2' => (int) $unit->number_of_units_player_2,
            'winner_id' => $unit->winner_id ? (int) $unit->winner_id : null, 'status' => $unit->status,
            'voided_at' => $unit->voided_at, 'win_reason' => $unit->win_reason, 'finish_type' => $unit->finish_type,
            'started_at' => $unit->started_at, 'finished_at' => $unit->finished_at,
            'shots' => $includeShots ? $unit->shots->map(fn (ChallengeShot $shot) => [
                'id' => (int) $shot->id, 'player_id' => (int) $shot->player_id,
                'shot_number' => (int) $shot->shot_number, 'visit_number' => $shot->visit_number,
                'shot_type' => $shot->shot_type, 'shot_result' => $shot->shot_result,
                'ball_types' => $shot->ball_types, 'balls_potted' => (int) $shot->balls_potted,
                'points_awarded' => (int) $shot->points_awarded, 'is_foul' => (bool) $shot->is_foul,
            ])->values()->all() : null,
        ];
    }

    private function hashPayload(string $action, ?int $challengeId, array $data): string
    {
        $canonical = function ($value) use (&$canonical) {
            if (! is_array($value)) return $value;
            if (! array_is_list($value)) ksort($value);
            foreach ($value as $key => $child) $value[$key] = $canonical($child);
            return $value;
        };
        return hash('sha256', json_encode($canonical([$action, $challengeId, $data]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function broadcast(int $challengeId): void
    {
        try { ChallengeScoreUpdated::dispatch($challengeId); }
        catch (Throwable $exception) { report($exception); }
    }

    private function broadcastDeletionSafely(int $challengeId): void
    {
        try { ChallengeDeleted::dispatch($challengeId); }
        catch (Throwable $exception) { report($exception); }
    }

    private function notifySafely(array $recipientIds, string $event, string $enTitle, string $enBody, string $arTitle, string $arBody, string $actionType, int $actionId, string $transitionKey): void
    {
        try { $this->notifications->dispatchSimple($recipientIds, $event, $enTitle, $enBody, $arTitle, $arBody, $actionType, $actionId, $transitionKey); }
        catch (Throwable $exception) { report($exception); }
    }
}
