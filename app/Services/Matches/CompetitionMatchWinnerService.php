<?php

namespace App\Services\Matches;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\Matches\MatchScoringAccess;
use App\Models\User;
use App\Services\Notifications\DatabaseNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CompetitionMatchWinnerService
{
    public function __construct(
        private readonly SingleEliminationProgressionResolver $singleEliminationProgression,
        private readonly DoubleEliminationBracketResolver $doubleEliminationProgression,
        private readonly DatabaseNotificationService $notifications,
    )
    {
    }

    /** @return array{match: CompetitionMatch, next_match: ?CompetitionMatch, next_match_created: bool} */
    public function setWinner(User $user, CompetitionMatch $match, int $winnerId): array
    {
        return DB::transaction(function () use ($user, $match, $winnerId): array {
            $competition = Competition::query()
                ->whereKey($match->competition_id)
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($user)->authorize('manage', $competition);

            if (in_array($competition->process_status, ['completed', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'match' => 'A winner cannot be recorded for a completed or cancelled competition.',
                ]);
            }

            $current = $competition->matches()
                ->whereKey($match->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($current->status === 'completed' || $current->winner_id !== null) {
                throw ValidationException::withMessages([
                    'winner_id' => 'A winner has already been recorded for this match.',
                ]);
            }

            if (!in_array($current->status, ['ready', 'in_progress'], true)) {
                throw ValidationException::withMessages([
                    'match' => 'A winner can only be set for a ready or in-progress match.',
                ]);
            }

            if ($current->matchDetails()->where('status', 'completed')->whereNull('voided_at')->exists()) {
                throw ValidationException::withMessages([
                    'winner_id' => 'This match already has completed scored units. Complete it through live scoring so the recorded unit results remain authoritative.',
                ]);
            }

            $playerIds = array_values(array_filter([
                $current->player_1_id,
                $current->player_2_id,
            ], fn ($id) => $id !== null));
            $playerIds = array_map('intval', $playerIds);

            if (!in_array($winnerId, $playerIds, true)) {
                throw ValidationException::withMessages([
                    'winner_id' => 'The winner must be one of the players assigned to this match.',
                ]);
            }

            return $this->finalizeWinnerWithinTransaction($competition, $current, $winnerId, (int) $user->getKey());
        }, 3);
    }

    /**
     * Finalize a previously locked match and advance its winner. The caller must
     * already be inside a transaction and hold locks on the Competition and Match.
     * This is shared by administrative winner selection and live-score completion.
     *
     * @return array{match: CompetitionMatch, next_match: ?CompetitionMatch, next_match_created: bool}
     */
    public function finalizeWinnerWithinTransaction(Competition $competition, CompetitionMatch $current, int $winnerId, ?int $actorUserId = null): array
    {
        if (in_array($competition->process_status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['match' => 'A winner cannot be recorded for a completed or cancelled competition.']);
        }
        if ($current->status === 'completed' || $current->winner_id !== null) {
            throw ValidationException::withMessages(['winner_id' => 'A winner has already been recorded for this match.']);
        }
        $playerIds = array_values(array_filter([$current->player_1_id, $current->player_2_id], fn ($id) => $id !== null));
        $playerIds = array_map('intval', $playerIds);
        if (!in_array($winnerId, $playerIds, true)) {
            throw ValidationException::withMessages(['winner_id' => 'The winner must be one of the players assigned to this match.']);
        }
        $previousCompetitionStatus = $competition->process_status;
        $destinationParticipantsBefore = $this->progressionDestinationParticipants($competition, $current);
        $current->winner_id = $winnerId;
        $current->loser_id = count($playerIds) === 2 ? (int) ($playerIds[0] === $winnerId ? $playerIds[1] : $playerIds[0]) : null;
        $current->status = 'completed';
        $current->finished_at = now('UTC');
        $current->save();
        $this->notifyMatchCompleted($competition, $current, $actorUserId);
        MatchScoringAccess::query()
            ->where('match_id', $current->getKey())
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now('UTC'), 'updated_at' => now('UTC')]);

        if ($competition->type === 'league') {
            $this->updateLeagueLifecycle($competition);
            $competition->save();
            if ($previousCompetitionStatus !== 'completed' && $competition->process_status === 'completed') {
                $this->notifyCompetitionCompleted($competition, 'competition.league.completed', $actorUserId);
            }

            $current->load([
                'player1:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player1.user:id,name', 'player1.country:id,name,iso2,iso3,flag_emoji',
                'player2:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player2.user:id,name', 'player2.country:id,name,iso2,iso3,flag_emoji',
                'venue:id,name,city',
            ]);

            return [
                'match' => $current,
                'next_match' => null,
                'next_match_created' => false,
                'loser_next_match' => null,
                'loser_next_match_created' => false,
            ];
        }

        if ($competition->format === 'double_elimination') {
            [$nextMatch, $nextMatchCreated, $loserNextMatch, $loserNextMatchCreated] = $this->advanceDoubleElimination($competition, $current);
            $winnerFinal = $competition->matches()->where('bracket_side', 'winners')->where('round_type', 'final')->where('status', 'completed')->exists();
            $losersFinal = $competition->matches()->where('bracket_side', 'losers')->where('round_type', 'final')->where('status', 'completed')->exists();
            $competition->process_status = ($winnerFinal && $losersFinal) ? 'completed' : 'in_progress';
            $competition->save();
            $this->notifyTournamentProgression($competition, $current, $nextMatch, $loserNextMatch, $destinationParticipantsBefore, $actorUserId);
            if ($previousCompetitionStatus !== 'completed' && $competition->process_status === 'completed') {
                $this->notifyCompetitionCompleted($competition, 'competition.tournament.completed', $actorUserId);
            }

            $relations = [
                'player1:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking', 'player1.user:id,name', 'player1.country:id,name,iso2,iso3,flag_emoji',
                'player2:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking', 'player2.user:id,name', 'player2.country:id,name,iso2,iso3,flag_emoji', 'venue:id,name,city',
            ];
            $current->load($relations);
            $nextMatch?->load($relations);
            $loserNextMatch?->load($relations);
            return [
                'match' => $current,
                'next_match' => $nextMatch,
                'next_match_created' => $nextMatchCreated,
                'loser_next_match' => $loserNextMatch,
                'loser_next_match_created' => $loserNextMatchCreated,
            ];
        }

        $nextRoundType = $this->nextRoundType($current->round_type);
        $nextMatch = null;
        $nextMatchCreated = false;
        $loserNextMatch = null;
        $loserNextMatchCreated = false;
        if ($nextRoundType !== null) {
            [$nextMatch, $nextMatchCreated] = $this->advanceWinner($competition, $current, $winnerId, $nextRoundType);
            if ($current->bracket_side !== 'losers') $competition->win_bracket_current_round = $nextRoundType;
            $competition->process_status = 'in_progress';
        } elseif ($current->round_type === 'final') {
            $hasLoserContinuation = $competition->format === 'double_elimination'
                && $current->loser_id !== null
                && $current->loser_next_match_number !== null;
            $competition->process_status = $hasLoserContinuation ? 'in_progress' : 'completed';
        }

        if ($competition->format === 'double_elimination'
            && $current->loser_id !== null
            && $current->loser_next_match_number !== null) {
            [$loserNextMatch, $loserNextMatchCreated] = $this->advanceLoser($competition, $current);
        }
        $competition->save();
        $this->notifyTournamentProgression($competition, $current, $nextMatch, $loserNextMatch, $destinationParticipantsBefore, $actorUserId);
        if ($previousCompetitionStatus !== 'completed' && $competition->process_status === 'completed') {
            $this->notifyCompetitionCompleted($competition, 'competition.tournament.completed', $actorUserId);
        }

        $relations = [
            'player1:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking', 'player1.user:id,name', 'player1.country:id,name,iso2,iso3,flag_emoji',
            'player2:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking', 'player2.user:id,name', 'player2.country:id,name,iso2,iso3,flag_emoji', 'venue:id,name,city',
        ];
        $current->load($relations);
        $nextMatch?->load($relations);
        $loserNextMatch?->load($relations);
        return [
            'match' => $current,
            'next_match' => $nextMatch,
            'next_match_created' => $nextMatchCreated,
            'loser_next_match' => $loserNextMatch,
            'loser_next_match_created' => $loserNextMatchCreated,
        ];
    }

    /** @return array<int,array<int,int>> keyed by destination match id */
    private function progressionDestinationParticipants(Competition $competition, CompetitionMatch $source): array
    {
        $matchNumbers = [];
        if ($competition->format === 'double_elimination') {
            $node = $this->doubleEliminationProgression->node($competition, (int) $source->match_number);
            $matchNumbers = array_filter([$node['winner_next'], $node['loser_next']]);
        } elseif ($source->winner_next_match_number !== null) {
            $matchNumbers = [(int) $source->winner_next_match_number];
        }

        if ($matchNumbers === []) {
            return [];
        }

        return $competition->matches()
            ->whereIn('match_number', $matchNumbers)
            ->get(['id', 'player_1_id', 'player_2_id'])
            ->mapWithKeys(fn (CompetitionMatch $match) => [$match->getKey() => array_values(array_filter([
                $match->player_1_id === null ? null : (int) $match->player_1_id,
                $match->player_2_id === null ? null : (int) $match->player_2_id,
            ]))])
            ->all();
    }

    private function notifyMatchCompleted(Competition $competition, CompetitionMatch $match, ?int $actorUserId): void
    {
        $participants = $this->activeMatchParticipants($match, $actorUserId);
        foreach ($participants as [$recipient, $opponentName, $opponentNameAr]) {
            $this->notifications->dispatchSimple(
                [$recipient],
                'match.completed',
                'Match Result Recorded',
                sprintf('Your match against %s in %s has been completed.', $opponentName, $competition->name),
                'تم تسجيل نتيجة المباراة',
                sprintf('اكتملت مباراتك أمام %s في %s.', $opponentNameAr, $competition->name),
                'match',
                $match->getKey(),
                'match:'.$match->getKey().':completed',
            );
        }
    }

    /** @param array<int,array<int,int>> $before */
    private function notifyTournamentProgression(
        Competition $competition,
        CompetitionMatch $source,
        ?CompetitionMatch $winnerDestination,
        ?CompetitionMatch $loserDestination,
        array $before,
        ?int $actorUserId,
    ): void {
        if ($competition->type !== 'tournament') {
            return;
        }

        $winnerPlayer = $source->winner;
        $winnerUser = $winnerPlayer?->user;
        if ($winnerUser && $winnerUser->status === 'ACTIVE' && ! $winnerPlayer->admin_blocked
            && ($actorUserId === null || (int) $winnerUser->getKey() !== $actorUserId)
            && ($winnerDestination || $loserDestination)) {
            $this->notifications->dispatchSimple(
                [$winnerUser],
                'competition.player.advanced',
                'You Advanced',
                sprintf('You advanced in %s and will continue in the tournament bracket.', $competition->name),
                'تأهلت إلى المرحلة التالية',
                sprintf('تأهلت في %s وستواصل المنافسة في شجرة البطولة.', $competition->name),
                'competition',
                $competition->getKey(),
                'match:'.$source->getKey().':player-advanced',
            );
        }

        foreach ([$winnerDestination, $loserDestination] as $destination) {
            if (! $destination) {
                continue;
            }

            $oldPlayers = $before[$destination->getKey()] ?? [];
            $newPlayers = array_values(array_filter([
                $destination->player_1_id === null ? null : (int) $destination->player_1_id,
                $destination->player_2_id === null ? null : (int) $destination->player_2_id,
            ]));
            if (count($oldPlayers) >= 2 || count($newPlayers) < 2) {
                continue;
            }

            foreach ($this->activeMatchParticipants($destination, $actorUserId) as [$recipient]) {
                $this->notifications->dispatchSimple(
                    [$recipient],
                    'match.opponent.confirmed',
                    'Opponent Confirmed',
                    sprintf('Both players are now confirmed for match %d in %s.', $destination->match_number, $competition->name),
                    'تم تأكيد الخصم',
                    sprintf('تم تأكيد اللاعبين في المباراة رقم %d في %s.', $destination->match_number, $competition->name),
                    'match',
                    $destination->getKey(),
                    'match:'.$source->getKey().':opponent-confirmed:'.$destination->getKey(),
                );
            }
        }

        if ($source->loser_id !== null
            && ($competition->format !== 'double_elimination' || $loserDestination === null)) {
            $loser = $source->loser;
            $recipient = $loser?->user;
            if ($recipient && $recipient->status === 'ACTIVE' && ! $loser->admin_blocked
                && ($actorUserId === null || (int) $recipient->getKey() !== $actorUserId)) {
                $this->notifications->dispatchSimple(
                    [$recipient],
                    'competition.player.eliminated',
                    'Tournament Run Ended',
                    sprintf('Your tournament run in %s has ended. The final results are available.', $competition->name),
                    'انتهت مشاركتك في البطولة',
                    sprintf('انتهت مشاركتك في %s. يمكنك الاطلاع على النتائج النهائية.', $competition->name),
                    'competition',
                    $competition->getKey(),
                    'match:'.$source->getKey().':player-eliminated:'.$loser->getKey(),
                );
            }
        }
    }

    private function notifyCompetitionCompleted(Competition $competition, string $event, ?int $actorUserId): void
    {
        $participants = DB::table('competition_registrations as registrations')
            ->join('players', 'players.user_id', '=', 'registrations.user_id')
            ->join('users', 'users.id', '=', 'registrations.user_id')
            ->where('registrations.competition_id', $competition->getKey())
            ->where('registrations.status', 'approved')
            ->where('users.type', 'user')
            ->where('users.status', 'ACTIVE')
            ->whereNull('users.deleted_at')
            ->where('players.admin_blocked', false)
            ->whereNull('players.deleted_at');
        if ($event === 'competition.tournament.completed') {
            $participants->join('matches', function ($join): void {
                $join->on('matches.player_1_id', '=', 'players.id')
                    ->orOn('matches.player_2_id', '=', 'players.id');
            })->where('matches.competition_id', $competition->getKey());
        }
        $recipientIds = $participants->distinct()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $isLeague = $event === 'competition.league.completed';
        $this->notifications->dispatchSimple(
            $recipientIds,
            $event,
            $isLeague ? 'League Completed' : 'Tournament Completed',
            sprintf('%s has been completed. Final results are now available.', $competition->name),
            $isLeague ? 'اكتمل الدوري' : 'اكتملت البطولة',
            sprintf('اكتملت %s، وأصبحت النتائج النهائية متاحة الآن.', $competition->name),
            'competition',
            $competition->getKey(),
            'competition:'.$competition->getKey().':completed',
            $actorUserId,
        );
    }

    /** @return list<array{0:User,1:string,2:string}> */
    private function activeMatchParticipants(CompetitionMatch $match, ?int $actorUserId): array
    {
        $match->loadMissing(['player1.user', 'player2.user']);
        $players = collect([$match->player1, $match->player2])->filter()->values();

        return $players->map(function ($player) use ($players, $actorUserId): ?array {
            $user = $player->user;
            if (! $user || $user->status !== 'ACTIVE' || $player->admin_blocked
                || ($actorUserId !== null && (int) $user->getKey() === $actorUserId)) {
                return null;
            }

            $opponent = $players->first(fn ($candidate) => (int) $candidate->getKey() !== (int) $player->getKey());
            $nameEn = $opponent?->full_name ?: $opponent?->user?->name ?: 'your opponent';
            $nameAr = $opponent?->full_name ?: $opponent?->user?->name ?: 'منافسك';

            return [$user, $nameEn, $nameAr];
        })->filter()->all();
    }

    /** League matches are independent fixtures; only the complete generated set ends the League. */
    private function updateLeagueLifecycle(Competition $competition): void
    {
        $approvedPlayerCount = DB::table('competition_registrations as registrations')
            ->join('players', 'players.user_id', '=', 'registrations.user_id')
            ->where('registrations.competition_id', $competition->getKey())
            ->where('registrations.status', 'approved')
            ->whereNull('players.deleted_at')
            ->distinct()
            ->count('players.id');
        $expectedFixtureCount = intdiv($approvedPlayerCount * max($approvedPlayerCount - 1, 0), 2);

        $matches = $competition->matches();
        $totalMatches = (clone $matches)->count();
        $completedMatches = (clone $matches)->where('status', 'completed')->count();
        $hasNonLeagueProgression = (clone $matches)
            ->where(function ($query): void {
                $query->where('round_type', '!=', 'regular_round')
                    ->orWhere('is_player_2_bye', true)
                    ->orWhereNotNull('winner_next_match_number')
                    ->orWhereNotNull('loser_next_match_number')
                    ->orWhereNotNull('player_1_source_match_id')
                    ->orWhereNotNull('player_2_source_match_id');
            })
            ->exists();

        $isComplete = $expectedFixtureCount > 0
            && $totalMatches === $expectedFixtureCount
            && $completedMatches === $expectedFixtureCount
            && !$hasNonLeagueProgression;

        if ($isComplete) {
            $approvedPlayerIds = DB::table('competition_registrations as registrations')
                ->join('players', 'players.user_id', '=', 'registrations.user_id')
                ->where('registrations.competition_id', $competition->getKey())
                ->where('registrations.status', 'approved')
                ->whereNull('players.deleted_at')
                ->distinct()
                ->pluck('players.id')
                ->map(fn ($id) => (int) $id)
                ->flip();
            $pairings = (clone $matches)
                ->select(['player_1_id', 'player_2_id'])
                ->where('round_type', 'regular_round')
                ->get();
            $pairKeys = [];

            foreach ($pairings as $pairing) {
                $player1Id = (int) $pairing->player_1_id;
                $player2Id = (int) $pairing->player_2_id;
                if ($player1Id === $player2Id
                    || !$approvedPlayerIds->has($player1Id)
                    || !$approvedPlayerIds->has($player2Id)) {
                    $isComplete = false;
                    break;
                }

                $pair = [$player1Id, $player2Id];
                sort($pair);
                $key = implode(':', $pair);
                if (isset($pairKeys[$key])) {
                    $isComplete = false;
                    break;
                }
                $pairKeys[$key] = true;
            }

            $isComplete = $isComplete && count($pairKeys) === $expectedFixtureCount;
        }

        $competition->process_status = $isComplete ? 'completed' : 'in_progress';
    }

    /** @return array{0:?CompetitionMatch,1:bool,2:?CompetitionMatch,3:bool} */
    private function advanceDoubleElimination(Competition $competition, CompetitionMatch $source): array
    {
        $sourceNode = $this->doubleEliminationProgression->node($competition, (int) $source->match_number);

        $next = null;
        $loserNext = null;
        $nextCreated = false;
        $loserCreated = false;
        if ($sourceNode['winner_next'] !== null) {
            [$next, $nextCreated] = $this->routeDoubleEliminationResult($competition, $source, (int) $source->winner_id, (int) $sourceNode['winner_next'], 'winner');
            if ($sourceNode['side'] === 'winners') {
                $competition->win_bracket_current_round = $next->round_type;
            }
        }
        if ($source->loser_id !== null && $sourceNode['loser_next'] !== null) {
            [$loserNext, $loserCreated] = $this->routeDoubleEliminationResult($competition, $source, (int) $source->loser_id, (int) $sourceNode['loser_next'], 'loser');
            $competition->lose_bracket_current_round = 'losers_round_'.min(max((int) $loserNext->round_number - 1, 1), 12);
        } elseif ($sourceNode['side'] === 'losers' && $sourceNode['winner_next'] === null) {
            $competition->lose_bracket_current_round = 'completed';
        }

        return [$next, $nextCreated, $loserNext, $loserCreated];
    }

    /** @return array{0:CompetitionMatch,1:bool} */
    private function routeDoubleEliminationResult(Competition $competition, CompetitionMatch $source, int $playerId, int $destinationNumber, string $result): array
    {
        $node = $this->doubleEliminationProgression->node($competition, $destinationNumber);
        if (!array_key_exists('incoming', $node)) {
            throw ValidationException::withMessages(['bracket' => "Match {$destinationNumber} is not a valid destination node in the generated bracket."]);
        }
        $incomingIndex = null;
        foreach ($node['incoming'] as $index => $incoming) {
            if ($incoming['number'] === (int) $source->match_number && $incoming['result'] === $result) {
                $incomingIndex = $index;
                break;
            }
        }
        if ($incomingIndex === null || count($node['incoming']) !== 2) {
            throw ValidationException::withMessages(['bracket' => "Match {$destinationNumber} has no deterministic slot for Match {$source->match_number} {$result}."]);
        }
        $slot = $incomingIndex + 1;
        $sourceIdColumn = "player_{$slot}_source_match_id";
        $sourceResultColumn = "player_{$slot}_source_result";
        $playerColumn = "player_{$slot}_id";
        $destination = $competition->matches()->where('match_number', $destinationNumber)->lockForUpdate()->first();
        $created = false;
        if (!$destination) {
            $destination = new CompetitionMatch();
            $destination->competition_id = $competition->getKey();
            $destination->match_number = $destinationNumber;
            $destination->round_number = $node['round'];
            $destination->round_type = $node['type'];
            $destination->bracket_side = $node['side'];
            $destination->status = 'waiting_for_players';
            $destination->is_player_2_bye = false;
            $destination->player_1_score = 0;
            $destination->player_2_score = 0;
            $destination->winner_next_match_number = $node['winner_next'];
            $destination->loser_next_match_number = $node['loser_next'];
            $destination->winner_plays_against_winner_of_match_number = $node['opponent'] ?? null;
            foreach ($node['incoming'] as $index => $feeder) {
                $feederMatch = $competition->matches()->where('match_number', $feeder['number'])->first();
                $targetSlot = $index + 1;
                $destination->{"player_{$targetSlot}_source_match_id"} = $feederMatch?->getKey();
                $destination->{"player_{$targetSlot}_source_result"} = $feeder['result'];
                if ($feederMatch && $feederMatch->status === 'completed') {
                    $destination->{"player_{$targetSlot}_id"} = $feeder['result'] === 'winner' ? $feederMatch->winner_id : $feederMatch->loser_id;
                }
            }
            $created = true;
        } else {
            if ((int) $destination->round_number !== $node['round'] || $destination->round_type !== $node['type'] || $destination->bracket_side !== $node['side']) {
                throw ValidationException::withMessages(['bracket' => "Existing Match {$destinationNumber} has round metadata that conflicts with the deterministic double-elimination bracket; repair its metadata before progression."]);
            }
            if ($destination->winner_next_match_number !== $node['winner_next'] || $destination->loser_next_match_number !== $node['loser_next']) {
                throw ValidationException::withMessages(['bracket' => "Existing Match {$destinationNumber} has progression metadata that conflicts with the deterministic double-elimination bracket; repair it before progression."]);
            }
            foreach ($node['incoming'] as $index => $feeder) {
                $targetSlot = $index + 1;
                $expected = $competition->matches()->where('match_number', $feeder['number'])->value('id');
                $existingSource = $destination->{"player_{$targetSlot}_source_match_id"};
                if ($existingSource !== null && $expected !== null && (int) $existingSource !== (int) $expected) {
                    throw ValidationException::withMessages(['bracket' => "Existing Match {$destinationNumber} has an incorrect source-match assignment; preserve results and repair the slot before progression."]);
                }
                if ($destination->{"player_{$targetSlot}_source_result"} !== null && $destination->{"player_{$targetSlot}_source_result"} !== $feeder['result']) {
                    throw ValidationException::withMessages(['bracket' => "Existing Match {$destinationNumber} has an incorrect source-result assignment; repair it before progression."]);
                }
            }
        }

        $linkedSource = $destination->{$sourceIdColumn};
        if ($linkedSource !== null && (int) $linkedSource !== (int) $source->getKey()) {
            throw ValidationException::withMessages(['bracket' => "Match {$destinationNumber} slot {$slot} is linked to an unexpected source match."]);
        }
        if ($destination->{$playerColumn} !== null && (int) $destination->{$playerColumn} !== $playerId) {
            throw ValidationException::withMessages(['bracket' => "Match {$destinationNumber} slot {$slot} already contains a different player."]);
        }
        if (in_array($destination->status, ['in_progress', 'completed'], true) && $destination->{$playerColumn} === null) {
            throw ValidationException::withMessages(['bracket' => "Started Match {$destinationNumber} cannot be changed by bracket progression."]);
        }
        $destination->{$sourceIdColumn} = $source->getKey();
        $destination->{$sourceResultColumn} = $result;
        $destination->{$playerColumn} = $playerId;
        if ($destination->player_1_id !== null && $destination->player_2_id !== null && $destination->status === 'waiting_for_players') {
            $destination->status = 'ready';
        }
        $destination->save();
        return [$destination, $created];
    }

    /**
     * Send the losing player into the configured losers-bracket destination.
     * The destination may already contain the loser from its paired source match.
     * It remains unscheduled until an Organizer sets its schedule.
     *
     * @return array{0: CompetitionMatch, 1: bool}
     */
    private function advanceLoser(Competition $competition, CompetitionMatch $sourceMatch): array
    {
        $destinationNumber = (int) $sourceMatch->loser_next_match_number;
        if ($destinationNumber === (int) $sourceMatch->match_number) {
            throw ValidationException::withMessages([
                'loser_next_match_number' => 'A match loser cannot advance to the same match.',
            ]);
        }

        $isConfiguredSource = (int) $sourceMatch->loser_next_match_number === $destinationNumber;
        if (!$isConfiguredSource) {
            throw ValidationException::withMessages([
                'loser_next_match_number' => 'The source match is missing from the configured loser-bracket progression.',
            ]);
        }

        $destination = $competition->matches()
            ->where('match_number', $destinationNumber)
            ->lockForUpdate()
            ->first();
        $created = false;
        if ($destination === null) {
            $destination = new CompetitionMatch();
            $destination->competition_id = $competition->getKey();
            $destination->match_number = $destinationNumber;
            $destination->round_number = (int) $sourceMatch->round_number + 1;
            $destination->round_type = $this->nextRoundType($sourceMatch->round_type) ?? 'final';
            $destination->bracket_side = 'losers';
            $destination->status = 'waiting_for_players';
            $destination->is_player_2_bye = false;
            $destination->player_1_score = 0;
            $destination->player_2_score = 0;
            $created = true;
        } elseif ($destination->bracket_side !== 'losers') {
            throw ValidationException::withMessages([
                'loser_next_match_number' => 'The configured loser destination is already assigned to a non-losers-bracket match.',
            ]);
        }

        if ((int) $destination->round_number !== (int) $sourceMatch->round_number + 1) {
            throw ValidationException::withMessages([
                'loser_next_match_number' => 'The configured losers-bracket destination must be in the following round.',
            ]);
        }

        if (in_array($destination->status, ['in_progress', 'completed'], true)) {
            throw ValidationException::withMessages([
                'loser_next_match_number' => 'A started or completed losers-bracket match cannot be changed by loser advancement.',
            ]);
        }

        // A losers-bracket destination can receive a winner from the prior
        // losers round and a loser from the winners bracket. Choose the slot
        // from the destination's persisted source links rather than ordering
        // only the loser feeders: the other slot may already be reserved for
        // a winner source.
        $linkedSlot = null;
        foreach ([1, 2] as $candidateSlot) {
            $candidateSource = $destination->{"player_{$candidateSlot}_source_match_id"};
            if ($candidateSource !== null && (int) $candidateSource === (int) $sourceMatch->getKey()) {
                $linkedSlot = $candidateSlot;
                break;
            }
        }

        $slot = $linkedSlot;
        if ($slot === null) {
            foreach ([1, 2] as $candidateSlot) {
                $candidateSource = $destination->{"player_{$candidateSlot}_source_match_id"};
                $candidatePlayer = $destination->{"player_{$candidateSlot}_id"};
                if ($candidateSource === null && $candidatePlayer === null) {
                    $slot = $candidateSlot;
                    break;
                }
            }
        }
        if ($slot === null) {
            throw ValidationException::withMessages([
                'loser_next_match_number' => 'The losers-bracket destination has no unassigned source slot for this match loser.',
            ]);
        }

        $sourceIdProperty = "player_{$slot}_source_match_id";
        $sourceResultProperty = "player_{$slot}_source_result";
        $playerProperty = "player_{$slot}_id";
        $loserId = (int) $sourceMatch->loser_id;

        if ($destination->{$sourceIdProperty} !== null
            && (int) $destination->{$sourceIdProperty} !== (int) $sourceMatch->getKey()) {
            throw ValidationException::withMessages([
                'loser_next_match_number' => 'The losers-bracket destination slot is already linked to another source match.',
            ]);
        }
        if ($destination->{$sourceResultProperty} !== null && $destination->{$sourceResultProperty} !== 'loser') {
            throw ValidationException::withMessages([
                'loser_next_match_number' => 'The destination slot is linked to a different source result.',
            ]);
        }
        if ($destination->{$playerProperty} !== null && (int) $destination->{$playerProperty} !== $loserId) {
            throw ValidationException::withMessages([
                'loser_next_match_number' => 'The losers-bracket destination slot already contains a different player.',
            ]);
        }

        $destination->{$sourceIdProperty} = $sourceMatch->getKey();
        $destination->{$sourceResultProperty} = 'loser';
        $destination->{$playerProperty} = $loserId;
        if ($destination->player_1_id !== null && $destination->player_2_id !== null) {
            $destination->status = 'ready';
        } else {
            $destination->status = 'waiting_for_players';
        }
        $destination->save();

        $loserRound = min(max((int) $sourceMatch->round_number, 1), 12);
        $currentLoserRound = $competition->lose_bracket_current_round;
        $currentLoserRoundNumber = is_string($currentLoserRound)
            && preg_match('/^losers_round_(\d+)$/', $currentLoserRound, $matches)
                ? (int) $matches[1]
                : 0;
        if ($currentLoserRound !== 'completed' && $loserRound > $currentLoserRoundNumber) {
            $competition->lose_bracket_current_round = 'losers_round_'.$loserRound;
        }

        return [$destination, $created];
    }

    private function nextRoundType(string $roundType): ?string
    {
        return match ($roundType) {
            'round_of_256' => 'round_of_128',
            'round_of_128' => 'round_of_64',
            'round_of_64' => 'round_of_32',
            'round_of_32' => 'round_of_16',
            'round_of_16' => 'quarter_final',
            'quarter_final' => 'semi_final',
            'semi_final' => 'final',
            default => null,
        };
    }

    private function advanceWinner(
        Competition $competition,
        CompetitionMatch $sourceMatch,
        int $winnerId,
        string $nextRoundType,
    ): array {
        $singleElimination = $competition->format === 'single_elimination';
        $progression = $singleElimination
            ? $this->singleEliminationProgression->forWinner($competition, $sourceMatch)
            : null;
        $targetMatchNumber = $progression['destination_match_number'] ?? $sourceMatch->winner_next_match_number;
        $sourceOpponentMatchNumber = $progression['source_opponent_match_number']
            ?? $sourceMatch->winner_plays_against_winner_of_match_number;
        $destinationOpponentMatchNumber = $progression['destination_opponent_match_number'] ?? null;
        $destinationWinnerNextMatchNumber = $progression['destination_winner_next_match_number'] ?? null;

        if ($sourceMatch->winner_next_match_number === null && $singleElimination) {
            $sourceMatch->winner_next_match_number = $targetMatchNumber;
            $sourceMatch->save();
        }

        $opponentSource = null;
        if ($sourceOpponentMatchNumber !== null) {
            $opponentSource = $competition->matches()
                ->where('match_number', $sourceOpponentMatchNumber)
                ->where('round_number', $sourceMatch->round_number)
                ->lockForUpdate()
                ->first();
        }

        $nextRoundNumber = (int) $sourceMatch->round_number + 1;
        $nextMatch = $targetMatchNumber !== null
            ? $competition->matches()
                ->where('match_number', $targetMatchNumber)
                ->lockForUpdate()
                ->first()
            : null;

        if ($nextMatch !== null && (int) $nextMatch->round_number !== $nextRoundNumber) {
            throw ValidationException::withMessages([
                'winner_next_match_number' => 'The configured next match must be in the next round.',
            ]);
        }
        if ($singleElimination && $nextMatch !== null && $nextMatch->round_type !== $nextRoundType) {
            throw ValidationException::withMessages([
                'winner_next_match_number' => 'The destination match has a round type that conflicts with the bracket progression.',
            ]);
        }

        if (!$singleElimination) {
            $nextMatch ??= $competition->matches()
                ->where('round_number', $nextRoundNumber)
                ->where(function ($query) use ($sourceMatch): void {
                    $query->where('player_1_source_match_id', $sourceMatch->getKey())
                        ->orWhere('player_2_source_match_id', $sourceMatch->getKey());
                })
                ->lockForUpdate()
                ->first();

            if (!$nextMatch && $opponentSource !== null) {
                $nextMatch = $competition->matches()
                    ->where('round_number', $nextRoundNumber)
                    ->where(function ($query) use ($opponentSource): void {
                        $query->where('player_1_source_match_id', $opponentSource->getKey())
                            ->orWhere('player_2_source_match_id', $opponentSource->getKey());
                    })
                    ->where(function ($query): void {
                        $query->whereNull('player_1_source_match_id')
                            ->orWhereNull('player_2_source_match_id');
                    })
                    ->lockForUpdate()
                    ->first();
            }
        }

        if (!$nextMatch) {
            $nextMatch = new CompetitionMatch();
            $nextMatch->competition_id = $competition->getKey();
            $nextMatch->match_number = $targetMatchNumber ?? (((int) $competition->matches()->max('match_number')) + 1);
            $nextMatch->round_number = $nextRoundNumber;
            $nextMatch->round_type = $nextRoundType;
            $nextMatch->bracket_side = $sourceMatch->bracket_side;
            $nextMatch->winner_plays_against_winner_of_match_number = $singleElimination
                ? $destinationOpponentMatchNumber
                : ($opponentSource?->match_number ?? null);
            $nextMatch->winner_next_match_number = $singleElimination
                ? $destinationWinnerNextMatchNumber
                : null;
            $nextMatch->venue_id = null;
            $nextMatch->table_number = null;
            $nextMatch->scheduled_at = null;
            $nextMatch->started_at = null;
            $nextMatch->finished_at = null;
            $nextMatch->is_player_2_bye = false;
            $nextMatch->player_1_score = 0;
            $nextMatch->player_2_score = 0;
            $nextMatch->status = 'waiting_for_players';
            $this->assignWinnerToNextMatch($nextMatch, $sourceMatch, $winnerId, $opponentSource, $singleElimination, $sourceOpponentMatchNumber);
            $nextMatch->save();

            return [$nextMatch, true];
        }

        if ($singleElimination) {
            if ((int) $nextMatch->round_number !== $nextRoundNumber) {
                throw ValidationException::withMessages([
                    'winner_next_match_number' => 'The configured next match must be in the following round.',
                ]);
            }

            if ($nextMatch->winner_plays_against_winner_of_match_number !== null
                && (int) $nextMatch->winner_plays_against_winner_of_match_number !== (int) $destinationOpponentMatchNumber) {
                throw ValidationException::withMessages([
                    'winner_next_match_number' => 'The destination match is already linked to a different opponent match.',
                ]);
            }
            if ($nextMatch->winner_next_match_number !== null
                && (int) $nextMatch->winner_next_match_number !== (int) $destinationWinnerNextMatchNumber) {
                throw ValidationException::withMessages([
                    'winner_next_match_number' => 'The destination match has conflicting next-round progression metadata.',
                ]);
            }

            $nextMatch->winner_plays_against_winner_of_match_number = $destinationOpponentMatchNumber;
            $nextMatch->winner_next_match_number = $destinationWinnerNextMatchNumber;
        }

        $this->assignWinnerToNextMatch($nextMatch, $sourceMatch, $winnerId, $opponentSource, $singleElimination, $sourceOpponentMatchNumber);
        $nextMatch->save();

        return [$nextMatch, false];
    }

    private function assignWinnerToNextMatch(
        CompetitionMatch $nextMatch,
        CompetitionMatch $sourceMatch,
        int $winnerId,
        ?CompetitionMatch $opponentSource,
        bool $singleElimination,
        ?int $opponentMatchNumber,
    ): void {
        if ($singleElimination && $opponentMatchNumber !== null) {
            $playerOneSourceNumber = min((int) $sourceMatch->match_number, $opponentMatchNumber);
            $sourceSlot = (int) $sourceMatch->match_number === $playerOneSourceNumber ? 1 : 2;
        } elseif ((int) $nextMatch->player_1_source_match_id === (int) $sourceMatch->getKey()) {
            $sourceSlot = 1;
        } elseif ((int) $nextMatch->player_2_source_match_id === (int) $sourceMatch->getKey()) {
            $sourceSlot = 2;
        } elseif ($nextMatch->player_1_source_match_id === null && $nextMatch->player_1_id === null) {
            $sourceSlot = 1;
        } elseif ($nextMatch->player_2_source_match_id === null && $nextMatch->player_2_id === null) {
            $sourceSlot = 2;
        } else {
            throw ValidationException::withMessages([
                'winner_id' => 'The destination match has no available player slot for this winner.',
            ]);
        }

        $otherSlot = $sourceSlot === 1 ? 2 : 1;
        $sourceIdProperty = "player_{$sourceSlot}_source_match_id";
        $sourceResultProperty = "player_{$sourceSlot}_source_result";
        $playerProperty = "player_{$sourceSlot}_id";

        if ($nextMatch->{$sourceIdProperty} !== null
            && (int) $nextMatch->{$sourceIdProperty} !== (int) $sourceMatch->getKey()) {
            throw ValidationException::withMessages([
                'winner_id' => 'The destination player slot is already linked to a different source match.',
            ]);
        }
        if ($nextMatch->{$playerProperty} !== null && (int) $nextMatch->{$playerProperty} !== $winnerId) {
            throw ValidationException::withMessages([
                'winner_id' => 'The destination player slot already contains a different player.',
            ]);
        }
        if (in_array($nextMatch->status, ['in_progress', 'completed'], true)
            && ((int) $nextMatch->{$sourceIdProperty} !== (int) $sourceMatch->getKey()
                || (int) $nextMatch->{$playerProperty} !== $winnerId)) {
            throw ValidationException::withMessages([
                'winner_id' => 'A started or completed destination match cannot be changed by winner advancement.',
            ]);
        }

        $nextMatch->{$sourceIdProperty} = $sourceMatch->getKey();
        $nextMatch->{$sourceResultProperty} = 'winner';
        $nextMatch->{$playerProperty} = $winnerId;

        if ($opponentSource !== null) {
            $otherSourceIdProperty = "player_{$otherSlot}_source_match_id";
            $otherSourceResultProperty = "player_{$otherSlot}_source_result";
            $otherPlayerProperty = "player_{$otherSlot}_id";

            if ($nextMatch->{$otherSourceIdProperty} !== null
                && (int) $nextMatch->{$otherSourceIdProperty} !== (int) $opponentSource->getKey()) {
                throw ValidationException::withMessages([
                    'winner_id' => 'The other destination slot is already linked to a different source match.',
                ]);
            }
            if ($opponentSource->winner_id !== null
                && $nextMatch->{$otherPlayerProperty} !== null
                && (int) $nextMatch->{$otherPlayerProperty} !== (int) $opponentSource->winner_id) {
                throw ValidationException::withMessages([
                    'winner_id' => 'The other destination slot already contains a different player.',
                ]);
            }

            $nextMatch->{$otherSourceIdProperty} = $opponentSource->getKey();
            $nextMatch->{$otherSourceResultProperty} = 'winner';
            if ($opponentSource->winner_id !== null) {
                $nextMatch->{$otherPlayerProperty} = $opponentSource->winner_id;
            }
        }

        if (in_array($nextMatch->status, ['in_progress', 'completed'], true)
            && ($nextMatch->player_1_id === null || $nextMatch->player_2_id === null)) {
            throw ValidationException::withMessages([
                'winner_id' => 'A started or completed destination match cannot be changed by winner advancement.',
            ]);
        }

        if ($nextMatch->status === 'waiting_for_players'
            && $nextMatch->player_1_id !== null
            && $nextMatch->player_2_id !== null) {
            $nextMatch->status = 'ready';
        }
    }
}
