<?php

namespace App\Services\Matches;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\Organizer\Organizer;
use App\Models\User;
use App\Models\Venue\Venue;
use App\Services\Notifications\DatabaseNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompetitionMatchGenerationService
{
    public function __construct(
        private readonly SingleEliminationProgressionResolver $singleEliminationProgression,
        private readonly DoubleEliminationBracketResolver $doubleEliminationProgression,
        private readonly DatabaseNotificationService $notifications,
    )
    {
    }

    /** @param array{competition_id: int|string, matches: array<int, array<string, mixed>>} $data */
    public function generate(User $user, array $data): array
    {
        return DB::transaction(function () use ($user, $data): array {
            $organizer = Organizer::query()
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if (!$user->is_organizer || !$organizer) {
                throw new AuthorizationException('An Organizer profile is required to generate matches.');
            }

            $competition = $organizer->competitions()
                ->whereKey($data['competition_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($competition->is_match_generated || $competition->matches()->exists()) {
                throw ValidationException::withMessages([
                    'competition_id' => 'Matches have already been generated for this competition.',
                ]);
            }

            if ($competition->process_status !== 'waiting_registration') {
                throw ValidationException::withMessages([
                    'competition_id' => 'Matches can only be generated while the competition is waiting for registration.',
                ]);
            }

            if ($competition->type === 'league') {
                $scheduleMatches = filter_var($data['schedule_matches'] ?? true, FILTER_VALIDATE_BOOLEAN);

                if ($scheduleMatches) {
                    $this->applySchedulingDefaults($competition, $user);
                }

                return $this->generateLeagueFixtures($competition, $scheduleMatches, (int) $user->getKey());
            }

            if ($competition->format === 'single_elimination') {
                $this->singleEliminationProgression->validateOpeningRound($data['matches']);
            }
            if ($competition->format === 'double_elimination') {
                $this->doubleEliminationProgression->validateOpeningRoundPayload($data['matches']);
            }

            $this->assertPlayersAreApproved($competition, $data['matches']);
            $this->applySchedulingDefaults($competition, $user);

            $matchesToSchedule = collect($data['matches'])
                ->filter(fn (array $match) => !filter_var($match['is_player_2_bye'], FILTER_VALIDATE_BOOLEAN))
                ->values();
            $schedule = $this->buildSchedule($competition, $matchesToSchedule->count());
            $timezone = $schedule['timezone'];
            $durationMinutes = $schedule['duration_minutes'];
            $slots = $schedule['slots'];

            $rows = [];
            $now = now('UTC')->format('Y-m-d H:i:s');
            $slotIndex = 0;
            foreach ($data['matches'] as $match) {
                $player1 = $match['player_1_id'] ?? null;
                $player2 = $match['player_2_id'] ?? null;
                $isBye = filter_var($match['is_player_2_bye'], FILTER_VALIDATE_BOOLEAN);
                $slot = $isBye ? null : $slots[$slotIndex++];
                $slotStart = $slot['start'] ?? null;
                $slotEnd = $slot['end'] ?? null;
                $rows[] = [
                    'competition_id' => $competition->getKey(),
                    'match_number' => (int) $match['match_number'],
                    'winner_plays_against_winner_of_match_number' => $match['winner_plays_against_winner_of_match_number'] ?? null,
                    'winner_next_match_number' => $match['winner_next_match_number'] ?? null,
                    'loser_next_match_number' => $match['loser_next_match_number'] ?? null,
                    'round_number' => (int) $match['round_number'],
                    'round_type' => $match['round_type'],
                    'bracket_side' => $competition->format === 'double_elimination' ? 'winners' : null,
                    'status' => ($player1 !== null && $player2 !== null) || $isBye ? 'ready' : 'waiting_for_players',
                    'venue_id' => $slot['venue_id'] ?? null,
                    'table_number' => $slot['table_number'] ?? null,
                    'scheduled_at' => $slotStart?->format('Y-m-d H:i:s'),
                    // Initial values are planned slot boundaries, not actual match timestamps.
                    'started_at' => $slotStart?->format('Y-m-d H:i:s'),
                    'finished_at' => $slotEnd?->format('Y-m-d H:i:s'),
                    'player_1_id' => $player1,
                    'player_2_id' => $player2,
                    'is_player_2_bye' => $isBye,
                    'player_1_source_match_id' => null,
                    'player_1_source_result' => null,
                    'player_2_source_match_id' => null,
                    'player_2_source_result' => null,
                    'player_1_score' => 0,
                    'player_2_score' => 0,
                    'winner_id' => null,
                    'loser_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            CompetitionMatch::query()->insert($rows);

            $competition->is_match_generated = true;
            $competition->process_status = 'match_generated';
            $competition->win_bracket_current_round = $this->currentWinningBracketRound($data['matches']);
            $competition->save();

            $participantUserIds = DB::table('competition_registrations as registrations')
                ->join('players', 'players.user_id', '=', 'registrations.user_id')
                ->join('users', 'users.id', '=', 'registrations.user_id')
                ->where('registrations.competition_id', $competition->getKey())
                ->where('registrations.status', 'approved')
                ->whereIn('players.id', collect($data['matches'])->flatMap(fn (array $match) => [
                    $match['player_1_id'] ?? null,
                    $match['player_2_id'] ?? null,
                ])->filter()->unique()->values())
                ->where('users.type', 'user')
                ->where('users.status', 'ACTIVE')
                ->whereNull('users.deleted_at')
                ->where('players.admin_blocked', false)
                ->whereNull('players.deleted_at')
                ->distinct()
                ->pluck('users.id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $this->notifications->dispatchSimple(
                $participantUserIds,
                'tournament.fixtures.published',
                'Tournament Fixtures Published',
                sprintf('%s fixtures have been published. Check the bracket for your matches.', $competition->name),
                'تم نشر جدول البطولة',
                sprintf('تم نشر جدول %s. اطّلع على شجرة البطولة لمعرفة مبارياتك.', $competition->name),
                'competition',
                $competition->getKey(),
                'competition:'.$competition->getKey().':tournament-fixtures-published',
                (int) $user->getKey(),
            );

            $matchNumbers = array_column($rows, 'match_number');
            $generatedMatches = CompetitionMatch::query()
                ->where('competition_id', $competition->getKey())
                ->whereIn('match_number', $matchNumbers)
                ->orderBy('match_number')
                ->get();

            return [
                'competition_id' => $competition->getKey(),
                'matches' => $generatedMatches,
                'schedule' => [
                    'timezone' => $timezone,
                    'estimated_match_duration_minutes' => $durationMinutes,
                    'total_match_count' => count($rows),
                    'scheduled_match_count' => $matchesToSchedule->count(),
                    'unscheduled_bye_count' => count($rows) - $matchesToSchedule->count(),
                    'available_slot_count' => count($slots),
                    'timestamps_are_planned' => true,
                ],
            ];
        }, 3);
    }

    /** Generate round-robin fixtures from the organizer-finalized approved League roster. */
    private function generateLeagueFixtures(Competition $competition, bool $scheduleMatches, int $actorUserId): array
    {
        if ($competition->format !== 'round_robin') {
            throw ValidationException::withMessages([
                'format' => 'League competitions must use the round_robin format.',
            ]);
        }

        $playerIds = DB::table('competition_registrations as registrations')
            ->join('players', 'players.user_id', '=', 'registrations.user_id')
            ->join('users', 'users.id', '=', 'registrations.user_id')
            ->where('registrations.competition_id', $competition->getKey())
            ->where('registrations.status', 'approved')
            ->where('users.type', 'user')
            ->where('users.status', 'ACTIVE')
            ->whereNull('users.deleted_at')
            ->where('players.admin_blocked', false)
            ->whereNull('players.deleted_at')
            ->orderByRaw('COALESCE(registrations.approved_at, registrations.created_at)')
            ->orderBy('registrations.id')
            ->orderBy('players.id')
            ->lockForUpdate()
            ->pluck('players.id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        // `competitions.rounds` is the configured fixture-round count derived
        // from max_players in the current League form. It is not a cycle/leg
        // count. A start uses one complete round robin for the actual roster.
        $playerCount = count($playerIds);
        $fixtureRoundCount = $playerCount % 2 === 0 ? $playerCount - 1 : $playerCount;
        $organizationalRounds = app(RoundRobinFixtureGenerator::class)->generate($playerIds, $fixtureRoundCount);
        $now = now('UTC')->format('Y-m-d H:i:s');
        $rows = [];
        $matchNumber = 1;

        foreach ($organizationalRounds as $roundIndex => $fixtures) {
            foreach ($fixtures as $fixture) {
                $rows[] = [
                    'competition_id' => $competition->getKey(),
                    'match_number' => $matchNumber++,
                    'winner_plays_against_winner_of_match_number' => null,
                    'winner_next_match_number' => null,
                    'loser_next_match_number' => null,
                    'round_number' => $roundIndex + 1,
                    'round_type' => 'regular_round',
                    'bracket_side' => null,
                    'status' => 'ready',
                    'venue_id' => null,
                    'table_number' => null,
                    'scheduled_at' => null,
                    'started_at' => null,
                    'finished_at' => null,
                    'player_1_id' => $fixture['player_1_id'],
                    'player_2_id' => $fixture['player_2_id'],
                    'is_player_2_bye' => false,
                    'player_1_source_match_id' => null,
                    'player_1_source_result' => null,
                    'player_2_source_match_id' => null,
                    'player_2_source_result' => null,
                    'player_1_score' => 0,
                    'player_2_score' => 0,
                    'winner_id' => null,
                    'loser_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                'competition_id' => 'At least two approved Players are required to generate League fixtures.',
            ]);
        }

        $schedule = $scheduleMatches
            ? $this->buildSchedule($competition, count($rows))
            : ['timezone' => $competition->timezone, 'duration_minutes' => null, 'slots' => []];

        if ($scheduleMatches) {
            $this->assignRoundRobinSchedule($rows, $organizationalRounds, $schedule['slots']);
        }

        CompetitionMatch::query()->insert($rows);
        $competition->is_match_generated = true;
        $competition->process_status = 'in_progress';
        $competition->win_bracket_current_round = null;
        $competition->lose_bracket_current_round = null;
        $competition->save();

        $participantUserIds = DB::table('competition_registrations as registrations')
            ->join('players', 'players.user_id', '=', 'registrations.user_id')
            ->join('users', 'users.id', '=', 'registrations.user_id')
            ->where('registrations.competition_id', $competition->getKey())
            ->where('registrations.status', 'approved')
            ->whereIn('players.id', $playerIds)
            ->where('users.type', 'user')
            ->where('users.status', 'ACTIVE')
            ->whereNull('users.deleted_at')
            ->where('players.admin_blocked', false)
            ->whereNull('players.deleted_at')
            ->distinct()
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->notifications->dispatchSimple(
            $participantUserIds,
            'competition.league.started',
            'League Started',
            sprintf('%s has officially started. Fixtures are now available.', $competition->name),
            'بدأ الدوري',
            sprintf('بدأ %s رسميًا، وأصبحت المباريات متاحة الآن.', $competition->name),
            'competition',
            $competition->getKey(),
            'competition:'.$competition->getKey().':league-started',
            $actorUserId,
        );

        $generatedMatches = CompetitionMatch::query()
            ->where('competition_id', $competition->getKey())
            ->whereIn('match_number', array_column($rows, 'match_number'))
            ->orderBy('match_number')
            ->get();

        return [
            'competition_id' => $competition->getKey(),
            'matches' => $generatedMatches,
            'schedule' => [
                'generation_mode' => 'round_robin',
                'timezone' => $schedule['timezone'],
                'estimated_match_duration_minutes' => $schedule['duration_minutes'],
                'participant_count' => $playerCount,
                'organizational_rounds' => count($organizationalRounds),
                'total_match_count' => count($rows),
                'scheduled_match_count' => $scheduleMatches ? count($rows) : 0,
                'unscheduled_match_count' => $scheduleMatches ? 0 : count($rows),
                'unscheduled_bye_count' => 0,
                'available_slot_count' => count($schedule['slots']),
                'timestamps_are_planned' => $scheduleMatches,
            ],
        ];
    }

    /** @return array{timezone: ?string, duration_minutes: ?int, slots: array<int, array{venue_id:int, table_number:string, start:CarbonImmutable, end:CarbonImmutable}>} */
    private function buildSchedule(Competition $competition, int $matchCount): array
    {
        if ($matchCount === 0) {
            return ['timezone' => $competition->timezone, 'duration_minutes' => null, 'slots' => []];
        }

        $timezone = $competition->timezone;
        $venues = $competition->venues()
            ->orderBy('venues.id')
            ->lockForUpdate()
            ->get(['venues.id', 'venues.table_count', 'venues.is_active']);
        $activeVenues = $venues->filter(
            fn (Venue $venue) => $venue->is_active && (int) $venue->table_count > 0,
        )->values();

        if ($activeVenues->isEmpty()) {
            throw ValidationException::withMessages([
                'competition_id' => 'Assign at least one active venue with a positive table count before generating matches.',
            ]);
        }

        $startDate = $competition->start_date?->toDateString() ?? $competition->start_date;
        $endDate = $competition->end_date?->toDateString() ?? $competition->end_date ?? $startDate;
        if (!$startDate || !$timezone || !$competition->first_match_time || !$competition->checkout_time
            || $competition->estimated_match_value === null || $competition->estimated_match_type === null) {
            throw ValidationException::withMessages([
                'competition_id' => 'Set start_date, timezone, first_match_time, checkout_time, and estimated match duration before generating matches.',
            ]);
        }

        $durationMinutes = $this->durationInMinutes($competition);

        try {
            $startDay = CarbonImmutable::parse($startDate, $timezone)->startOfDay();
            $endDay = CarbonImmutable::parse($endDate, $timezone)->startOfDay();
            $firstTime = substr((string) $competition->first_match_time, 0, 5);
            $checkoutTime = substr((string) $competition->checkout_time, 0, 5);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'competition_id' => 'The competition scheduling timezone or dates are invalid.',
            ]);
        }

        if ($endDay->lt($startDay)) {
            throw ValidationException::withMessages([
                'competition_id' => 'end_date cannot be earlier than start_date when scheduling matches.',
            ]);
        }

        $slots = $this->availableSlots(
            $activeVenues,
            $startDay,
            $endDay,
            $firstTime,
            $checkoutTime,
            $timezone,
            $durationMinutes,
        );

        if (count($slots) < $matchCount) {
            throw ValidationException::withMessages([
                'matches' => sprintf(
                    'Insufficient conflict-free venue table slots: %d matches require scheduling, but only %d slots are available before checkout on the competition dates.',
                    $matchCount,
                    count($slots),
                ),
            ]);
        }

        return ['timezone' => $timezone, 'duration_minutes' => $durationMinutes, 'slots' => $slots];
    }

    /** Fill scheduling values omitted by Quick Create immediately before scheduled fixture generation. */
    private function applySchedulingDefaults(Competition $competition, User $organizerUser): void
    {
        $timezone = trim((string) $competition->timezone);
        if ($timezone === '') {
            $profileTimezone = $organizerUser->timezone;
            $timezone = $this->isValidTimezone($profileTimezone)
                ? $profileTimezone
                : (string) config('app.timezone', 'UTC');
            if (!$this->isValidTimezone($timezone)) {
                $timezone = 'UTC';
            }
            $competition->timezone = $timezone;
        }

        try {
            $localNow = CarbonImmutable::now($timezone);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'timezone' => 'Set a valid Competition timezone before generating matches.',
            ]);
        }

        if (!$competition->start_date) {
            $competition->start_date = $localNow->toDateString();
        }

        if (!$competition->first_match_time) {
            $competition->first_match_time = $localNow->format('H:i');
        }

        if (!$competition->checkout_time) {
            $startDate = $competition->start_date?->toDateString() ?? (string) $competition->start_date;
            $firstMatchTime = substr((string) $competition->first_match_time, 0, 5);
            try {
                $firstMatch = CarbonImmutable::createFromFormat(
                    '!Y-m-d H:i',
                    $startDate.' '.$firstMatchTime,
                    $timezone,
                );
            } catch (\Throwable) {
                $firstMatch = false;
            }

            if (!$firstMatch) {
                throw ValidationException::withMessages([
                    'competition_id' => 'The Competition start date or first match time is invalid.',
                ]);
            }

            $competition->checkout_time = $firstMatch->addHour()->format('H:i');
        }

        if ($competition->estimated_match_value === null && $competition->estimated_match_type === null) {
            $competition->estimated_match_value = 60;
            $competition->estimated_match_type = 'minute';
        } elseif ($competition->estimated_match_value === null) {
            $competition->estimated_match_value = $competition->estimated_match_type === 'hour' ? 1 : 60;
        } elseif ($competition->estimated_match_type === null) {
            $competition->estimated_match_type = 'minute';
        }

        $competition->save();
    }

    private function isValidTimezone(mixed $timezone): bool
    {
        if (!is_string($timezone) || $timezone === '') {
            return false;
        }

        try {
            new \DateTimeZone($timezone);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Assign each complete organizational round after the previous round's latest planned finish. */
    private function assignRoundRobinSchedule(array &$rows, array $rounds, array $slots): void
    {
        $rowIndex = 0;
        $slotIndex = 0;
        $roundStart = null;

        foreach ($rounds as $fixtures) {
            $roundFinish = null;
            foreach ($fixtures as $_fixture) {
                while (isset($slots[$slotIndex])
                    && $roundStart !== null
                    && $slots[$slotIndex]['start']->lt($roundStart)) {
                    $slotIndex++;
                }

                if (!isset($slots[$slotIndex])) {
                    throw ValidationException::withMessages([
                        'matches' => 'Insufficient conflict-free scheduling capacity to schedule every League round before checkout on the Competition dates.',
                    ]);
                }

                $slot = $slots[$slotIndex++];
                $rows[$rowIndex]['venue_id'] = $slot['venue_id'];
                $rows[$rowIndex]['table_number'] = $slot['table_number'];
                $rows[$rowIndex]['scheduled_at'] = $slot['start']->format('Y-m-d H:i:s');
                // These are planned slot boundaries, not actual match start/finish timestamps.
                $rows[$rowIndex]['started_at'] = $slot['start']->format('Y-m-d H:i:s');
                $rows[$rowIndex]['finished_at'] = $slot['end']->format('Y-m-d H:i:s');
                $roundFinish = $roundFinish === null || $slot['end']->gt($roundFinish)
                    ? $slot['end']
                    : $roundFinish;
                $rowIndex++;
            }

            $roundStart = $roundFinish;
        }
    }

    private function durationInMinutes(Competition $competition): int
    {
        $value = (int) $competition->estimated_match_value;
        $type = $competition->estimated_match_type;

        if ($value < 1 || !in_array($type, ['hour', 'minute'], true)) {
            throw ValidationException::withMessages([
                'competition_id' => 'Set a positive estimated_match_value and estimated_match_type of hour or minute.',
            ]);
        }

        $minutes = $type === 'hour' ? $value * 60 : $value;
        if (($type === 'hour' && $value > 12) || ($type === 'minute' && $value > 60)) {
            throw ValidationException::withMessages([
                'competition_id' => 'The estimated match duration exceeds the supported scheduling limit.',
            ]);
        }

        return $minutes;
    }

    /** @param array<int, array<string, mixed>> $matches */
    private function currentWinningBracketRound(array $matches): ?string
    {
        $roundOrder = [
            'round_of_256',
            'round_of_128',
            'round_of_64',
            'round_of_32',
            'round_of_16',
            'quarter_final',
            'semi_final',
            'final',
        ];

        $submittedRounds = collect($matches)
            ->pluck('round_type')
            ->filter(fn ($round) => in_array($round, $roundOrder, true));

        if ($submittedRounds->isEmpty()) {
            return null;
        }

        return $submittedRounds
            ->sortBy(fn (string $round) => array_search($round, $roundOrder, true))
            ->last();
    }

    /** @param array<int, array<string, mixed>> $matches */
    private function assertPlayersAreApproved(Competition $competition, array $matches): void
    {
        $playerIds = collect($matches)
            ->flatMap(fn (array $match) => [
                $match['player_1_id'] ?? null,
                $match['player_2_id'] ?? null,
            ])
            ->filter(fn ($id) => $id !== null)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($playerIds->isEmpty()) {
            return;
        }

        $eligiblePlayerIds = DB::table('competition_registrations as registrations')
            ->join('players', 'players.user_id', '=', 'registrations.user_id')
            ->where('registrations.competition_id', $competition->getKey())
            ->where('registrations.status', 'approved')
            ->whereIn('players.id', $playerIds->all())
            ->whereNull('players.deleted_at')
            ->distinct()
            ->pluck('players.id')
            ->map(fn ($id) => (int) $id);

        $unapprovedIds = $playerIds->diff($eligiblePlayerIds)->values();
        if ($unapprovedIds->isNotEmpty()) {
            throw ValidationException::withMessages([
                'matches' => 'Every supplied player must have an active approved registration for this competition. Player IDs not eligible: '.$unapprovedIds->implode(', ').'.',
            ]);
        }
    }

    /** @param Collection<int, Venue> $venues
     *  @return array<int, array{venue_id: int, table_number: string, start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function availableSlots(
        Collection $venues,
        CarbonImmutable $startDay,
        CarbonImmutable $endDay,
        string $firstTime,
        string $checkoutTime,
        string $timezone,
        int $durationMinutes,
    ): array {
        $windows = [];
        $day = $startDay;
        while ($day->lte($endDay)) {
            try {
                $windowStart = CarbonImmutable::createFromFormat('!Y-m-d H:i', $day->format('Y-m-d').' '.$firstTime, $timezone);
                $windowEnd = CarbonImmutable::createFromFormat('!Y-m-d H:i', $day->format('Y-m-d').' '.$checkoutTime, $timezone);
            } catch (\Throwable) {
                $windowStart = false;
                $windowEnd = false;
            }

            if (!$windowStart || !$windowEnd || !$windowEnd->gt($windowStart)) {
                throw ValidationException::withMessages([
                    'competition_id' => 'checkout_time must be later than first_match_time within each daily scheduling window.',
                ]);
            }

            $windows[] = [$windowStart, $windowEnd];
            $day = $day->addDay();
        }

        $rangeStart = $windows[0][0]->utc();
        $rangeEnd = $windows[count($windows) - 1][1]->utc();
        $venueIds = $venues->modelKeys();
        $existingMatches = CompetitionMatch::query()
            ->whereIn('venue_id', $venueIds)
            ->whereNotNull('table_number')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<', $rangeEnd->format('Y-m-d H:i:s'))
            ->where(fn ($query) => $query->whereNull('finished_at')
                ->orWhere('finished_at', '>', $rangeStart->format('Y-m-d H:i:s')))
            ->get(['venue_id', 'table_number', 'scheduled_at', 'finished_at']);

        $busy = [];
        foreach ($existingMatches as $existing) {
            $start = $existing->scheduled_at->copy()->utc()->getTimestamp();
            $end = $existing->finished_at?->copy()->utc()->getTimestamp();
            $busy[(int) $existing->venue_id][(string) $existing->table_number][] = [$start, $end];
        }

        $slots = [];
        foreach ($windows as [$windowStart, $windowEnd]) {
            for ($localStart = $windowStart; $localStart->addMinutes($durationMinutes)->lte($windowEnd); $localStart = $localStart->addMinutes($durationMinutes)) {
                $localEnd = $localStart->addMinutes($durationMinutes);
                foreach ($venues as $venue) {
                    for ($table = 1; $table <= (int) $venue->table_count; $table++) {
                        $utcStart = $localStart->utc();
                        $utcEnd = $localEnd->utc();
                        $candidateStart = $utcStart->getTimestamp();
                        $candidateEnd = $utcEnd->getTimestamp();
                        $tableNumber = (string) $table;
                        $hasConflict = false;

                        foreach ($busy[(int) $venue->getKey()][$tableNumber] ?? [] as [$occupiedStart, $occupiedEnd]) {
                            if ($occupiedStart < $candidateEnd
                                && ($occupiedEnd === null || $occupiedEnd > $candidateStart)) {
                                $hasConflict = true;
                                break;
                            }
                        }

                        if (!$hasConflict) {
                            $slots[] = [
                                'venue_id' => (int) $venue->getKey(),
                                'table_number' => $tableNumber,
                                'start' => $utcStart,
                                'end' => $utcEnd,
                            ];
                        }
                    }
                }
            }
        }

        return $slots;
    }
}
