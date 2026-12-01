<?php

namespace App\Services\Matches;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\User;
use App\Models\Venue\Venue;
use App\Services\Notifications\DatabaseNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CompetitionMatchScheduleService
{
    public function __construct(private readonly DatabaseNotificationService $notifications) {}

    /** @param array{venue_id: int|string, table_number: int|string, scheduled_at: string, duration_minutes?: int} $data */
    public function updateSchedule(User $user, CompetitionMatch $match, array $data): CompetitionMatch
    {
        return DB::transaction(function () use ($user, $match, $data): CompetitionMatch {
            $competition = Competition::query()
                ->whereKey($match->competition_id)
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($user)->authorize('manage', $competition);

            $current = $competition->matches()
                ->whereKey($match->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($current->is_player_2_bye) {
                throw ValidationException::withMessages([
                    'match' => 'Bye matches cannot be assigned a venue or schedule.',
                ]);
            }

            if (in_array($current->status, ['in_progress', 'completed'], true)) {
                throw ValidationException::withMessages([
                    'match' => 'The schedule cannot be changed after a match has started or completed.',
                ]);
            }

            $venue = $competition->venues()
                ->whereKey($data['venue_id'])
                ->where('venues.is_active', true)
                ->whereNull('venues.deleted_at')
                ->lockForUpdate()
                ->first(['venues.id', 'venues.table_count', 'venues.is_active']);

            if (!$venue) {
                throw ValidationException::withMessages([
                    'venue_id' => 'Select an active Venue assigned to this Competition.',
                ]);
            }

            $tableNumber = (int) $data['table_number'];
            if ($tableNumber > (int) $venue->table_count) {
                throw ValidationException::withMessages([
                    'table_number' => 'The selected table number exceeds the available tables at this Venue.',
                ]);
            }

            $timezone = $competition->timezone;
            if (!$timezone) {
                throw ValidationException::withMessages([
                    'scheduled_at' => 'Set a Competition timezone before scheduling matches.',
                ]);
            }

            $durationMinutes = $this->durationInMinutes($competition, $data['duration_minutes'] ?? null);
            $scheduledAt = $this->parseScheduledAt((string) $data['scheduled_at'], $timezone);
            $localStart = $scheduledAt->setTimezone($timezone);

            if ($scheduledAt->lt(CarbonImmutable::now($timezone))) {
                throw ValidationException::withMessages([
                    'scheduled_at' => 'The match cannot be scheduled before the current date and time.',
                ]);
            }

            $scheduledEnd = $localStart->addMinutes($durationMinutes);

            $utcStart = $scheduledAt->utc();
            $utcEnd = $scheduledEnd->utc();

            $conflictExists = CompetitionMatch::query()
                ->where('venue_id', $venue->getKey())
                ->where('table_number', (string) $tableNumber)
                ->whereKeyNot($current->getKey())
                ->whereNotNull('scheduled_at')
                ->where('scheduled_at', '<', $utcEnd->format('Y-m-d H:i:s'))
                ->where(function ($query) use ($utcStart): void {
                    $query->whereNull('finished_at')
                        ->orWhere('finished_at', '>', $utcStart->format('Y-m-d H:i:s'));
                })
                ->lockForUpdate()
                ->exists();

            if ($conflictExists) {
                throw ValidationException::withMessages([
                    'scheduled_at' => 'The selected Venue table is already assigned to an overlapping match.',
                ]);
            }

            $wasScheduled = $current->scheduled_at !== null;
            $previousSchedule = [
                'scheduled_at' => $current->scheduled_at?->utc()->format('Y-m-d H:i:s'),
                'venue_id' => $current->venue_id === null ? null : (int) $current->venue_id,
                'table_number' => $current->table_number === null ? null : (string) $current->table_number,
            ];
            $nextSchedule = [
                'scheduled_at' => $utcStart->format('Y-m-d H:i:s'),
                'venue_id' => (int) $venue->getKey(),
                'table_number' => (string) $tableNumber,
            ];
            $scheduleChanged = $previousSchedule !== $nextSchedule;

            $current->venue_id = $venue->getKey();
            $current->table_number = (string) $tableNumber;
            $current->scheduled_at = $utcStart->format('Y-m-d H:i:s');
            // These fields represent the planned slot boundaries until actual match timing is tracked.
            $current->started_at = $utcStart->format('Y-m-d H:i:s');
            $current->finished_at = $utcEnd->format('Y-m-d H:i:s');
            $current->save();

            if ($scheduleChanged) {
                $current->load([
                    'player1:id,user_id,full_name', 'player1.user:id,name,status',
                    'player2:id,user_id,full_name', 'player2.user:id,name,status',
                    'venue:id,name,city',
                ]);
                $this->dispatchScheduleNotifications(
                    $user,
                    $competition,
                    $current,
                    $wasScheduled,
                    $localStart,
                    $previousSchedule,
                    $nextSchedule,
                );
            }

            return $current->load([
                'player1:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player1.user:id,name',
                'player1.country:id,name,iso2,iso3,flag_emoji',
                'player2:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player2.user:id,name',
                'player2.country:id,name,iso2,iso3,flag_emoji',
                'venue:id,name,city',
            ]);
        }, 3);
    }

    /** @param array<string,mixed> $previous @param array<string,mixed> $next */
    private function dispatchScheduleNotifications(
        User $actor,
        Competition $competition,
        CompetitionMatch $match,
        bool $wasScheduled,
        CarbonImmutable $localStart,
        array $previous,
        array $next,
    ): void {
        $players = collect([$match->player1, $match->player2])->filter();
        $event = $wasScheduled ? 'match.rescheduled' : 'match.scheduled';
        $titleEn = $wasScheduled ? 'Match Rescheduled' : 'Match Scheduled';
        $titleAr = $wasScheduled ? 'تم تغيير موعد المباراة' : 'تم تحديد موعد المباراة';
        $englishTime = $localStart->locale('en')->isoFormat('MMMM D [at] h:mm A');
        $arabicTime = $localStart->locale('ar')->isoFormat('D MMMM [الساعة] h:mm A');
        $venueName = $match->venue?->name;
        $table = $match->table_number;
        $placeEn = $venueName ? ' at '.$venueName.($table ? ' (Table '.$table.')' : '') : '';
        $placeAr = $venueName ? ' في '.$venueName.($table ? ' (الطاولة '.$table.')' : '') : '';
        $verbEn = $wasScheduled ? 'has been rescheduled to' : 'is scheduled for';
        $transition = $wasScheduled
            ? 'match:'.$match->getKey().':rescheduled:'.hash('sha256', json_encode([$previous, $next, $match->getRawOriginal('updated_at')]))
            : 'match:'.$match->getKey().':scheduled';

        foreach ($players as $player) {
            $recipient = $player->user;
            if (! $recipient || $recipient->status !== 'ACTIVE' || (int) $recipient->getKey() === (int) $actor->getKey()) {
                continue;
            }

            $opponent = $players->first(fn ($candidate) => (int) $candidate->getKey() !== (int) $player->getKey());
            $opponentEn = $opponent?->full_name ?: $opponent?->user?->name ?: 'your opponent';
            $opponentAr = $opponent?->full_name ?: $opponent?->user?->name ?: 'منافسك';
            $this->notifications->dispatchSimple(
                [$recipient],
                $event,
                $titleEn,
                sprintf('Your match against %s %s %s%s (%s).', $opponentEn, $verbEn, $englishTime, $placeEn, $competition->timezone),
                $titleAr,
                $wasScheduled
                    ? sprintf('تم تغيير موعد مباراتك أمام %s إلى %s%s (%s).', $opponentAr, $arabicTime, $placeAr, $competition->timezone)
                    : sprintf('تم تحديد موعد مباراتك أمام %s يوم %s%s (%s).', $opponentAr, $arabicTime, $placeAr, $competition->timezone),
                'match',
                $match->getKey(),
                $transition,
            );
        }
    }

    private function durationInMinutes(Competition $competition, ?int $requestedMinutes = null): int
    {
        $value = (int) $competition->estimated_match_value;
        $type = $competition->estimated_match_type;
        $configuredMinutes = null;

        if ($value > 0 && in_array($type, ['hour', 'minute'], true)
            && !($type === 'hour' && $value > 12)
            && !($type === 'minute' && $value > 60)) {
            $configuredMinutes = $type === 'hour' ? $value * 60 : $value;
        }

        if ($requestedMinutes !== null) {
            $minutes = (int) $requestedMinutes;
            if ($minutes < 1 || $minutes > 720) {
                throw ValidationException::withMessages([
                    'duration_minutes' => 'The match duration must be between 1 and 720 minutes.',
                ]);
            }

            if ($configuredMinutes !== null && $minutes !== $configuredMinutes) {
                throw ValidationException::withMessages([
                    'duration_minutes' => 'The duration_minutes value must match the Competition estimated match duration.',
                ]);
            }

            return $minutes;
        }

        if ($configuredMinutes === null) {
            throw ValidationException::withMessages([
                'duration_minutes' => 'Provide duration_minutes or set a valid estimated match duration on the Competition.',
            ]);
        }

        return $configuredMinutes;
    }

    private function parseScheduledAt(string $value, string $timezone): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($value, $timezone);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'scheduled_at' => 'The scheduled_at value must be a valid date and time.',
            ]);
        }
    }
}
