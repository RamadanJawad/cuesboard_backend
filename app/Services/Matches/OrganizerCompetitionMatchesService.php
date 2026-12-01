<?php

namespace App\Services\Matches;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class OrganizerCompetitionMatchesService
{
    /** @param array{per_page?: int, page?: int, competition_id?: int, competition_type?: string, status?: string, round_type?: string, venue_id?: int|string, schedule_state?: string, search?: string} $filters */
    public function listAllForOrganizer(User $user, array $filters): LengthAwarePaginator
    {
        $organizer = $this->organizerFor($user);

        $query = CompetitionMatch::query()
            ->whereHas('competition', fn (Builder $competition) => $competition
                ->where('organizer_id', $organizer->getKey()))
            ->select([
                'id', 'competition_id', 'match_number', 'round_number', 'round_type', 'bracket_side',
                'status', 'venue_id', 'table_number', 'scheduled_at', 'started_at', 'finished_at',
                'player_1_id', 'player_2_id', 'is_player_2_bye', 'player_1_score', 'player_2_score',
                'winner_id', 'loser_id', 'created_at', 'updated_at',
            ])
            ->with([
                'competition:id,organizer_id,type,name,cover,game_type,discipline,format,process_status,stream_url,timezone',
                'player1:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player1.user:id,name',
                'player2:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player2.user:id,name',
                'venue:id,name,city',
            ])
            ->withCount([
                'matchDetails as recorded_units_count' => fn (Builder $units) => $units->where('status', 'completed')->whereNull('voided_at'),
            ]);

        if (isset($filters['competition_id'])) {
            $query->where('competition_id', $filters['competition_id']);
        }

        if (isset($filters['competition_type'])) {
            $query->whereHas('competition', fn (Builder $competition) => $competition
                ->where('type', $filters['competition_type']));
        }

        foreach (['status', 'round_type'] as $field) {
            if (isset($filters[$field])) $query->where($field, $filters[$field]);
        }

        if (isset($filters['venue_id'])) {
            $filters['venue_id'] === 'unassigned'
                ? $query->whereNull('venue_id')
                : $query->where('venue_id', $filters['venue_id']);
        }

        if (isset($filters['schedule_state'])) {
            $filters['schedule_state'] === 'scheduled'
                ? $query->whereNotNull('scheduled_at')
                : $query->whereNull('scheduled_at');
        }

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function (Builder $matches) use ($search): void {
                $matches
                    ->whereHas('competition', fn (Builder $competition) => $competition->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('player1', fn (Builder $player) => $player
                        ->where('full_name', 'like', '%'.$search.'%')
                        ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', '%'.$search.'%')))
                    ->orWhereHas('player2', fn (Builder $player) => $player
                        ->where('full_name', 'like', '%'.$search.'%')
                        ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', '%'.$search.'%')))
                    ->orWhereHas('venue', fn (Builder $venue) => $venue->where('name', 'like', '%'.$search.'%'));

                if (ctype_digit($search)) {
                    $matches->orWhere('match_number', (int) $search);
                }
            });
        }

        // Scheduled matches are ordered chronologically; unscheduled matches follow.
        // ID is the final deterministic tie-breaker. Persisted BYE records are included.
        return $query
            ->orderByRaw('CASE WHEN scheduled_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    /** @param array{per_page?: int, page?: int} $filters */
    public function listUpcomingAndUnscheduled(User $user, array $filters): LengthAwarePaginator
    {
        $now = now('UTC')->format('Y-m-d H:i:s');

        return $this->listableMatches($user)
            ->where('status', '!=', 'completed')
            ->where(fn ($query) => $query
                ->whereNull('scheduled_at')
                ->orWhere('scheduled_at', '>=', $now))
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    /** @param array{per_page?: int, page?: int} $filters */
    public function listInProgressAndUnscheduled(User $user, array $filters): LengthAwarePaginator
    {
        return $this->listableMatches($user)
            ->where('status', '!=', 'completed')
            ->where(fn ($query) => $query
                ->where('status', 'in_progress')
                ->orWhereNull('scheduled_at'))
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    /** @return Builder<CompetitionMatch> */
    private function listableMatches(User $user): Builder
    {
        $organizer = $this->organizerFor($user);

        return CompetitionMatch::query()
            ->select([
                'id', 'competition_id', 'match_number', 'winner_plays_against_winner_of_match_number',
                'winner_next_match_number', 'loser_next_match_number', 'round_number', 'round_type', 'bracket_side', 'status',
                'venue_id', 'table_number', 'scheduled_at', 'started_at', 'finished_at',
                'player_1_id', 'player_2_id', 'is_player_2_bye', 'player_1_source_match_id',
                'player_1_source_result', 'player_2_source_match_id', 'player_2_source_result',
                'player_1_score', 'player_2_score', 'winner_id', 'loser_id', 'created_at', 'updated_at',
            ])
            ->whereHas('competition', fn ($query) => $query->where('organizer_id', $organizer->getKey()))
            ->where('is_player_2_bye', false)
            ->with([
                'competition:id,organizer_id,type,name,cover,city,start_date,end_date',
                'player1:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player1.user:id,name',
                'player1.country:id,name,iso2,iso3,flag_emoji',
                'player2:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player2.user:id,name',
                'player2.country:id,name,iso2,iso3,flag_emoji',
                'venue:id,name,city',
            ])
            // Scheduled matches appear chronologically first; unscheduled matches follow in a stable order.
            ->orderByRaw('CASE WHEN scheduled_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('scheduled_at')
            ->orderBy('competition_id')
            ->orderBy('round_number')
            ->orderBy('match_number')
            ->orderBy('id');
    }

    private function organizerFor(User $user): \App\Models\Organizer\Organizer
    {
        if (! $user->is_organizer || ! ($organizer = $user->organizer)) {
            throw new AuthorizationException('An Organizer profile is required to view matches.');
        }

        return $organizer;
    }

    public function getForOrganizer(User $user, Competition $competition): Competition
    {
        Gate::forUser($user)->authorize('manage', $competition);

        return $competition->load([
            'matches' => fn ($query) => $query
                ->select([
                    'id', 'competition_id', 'match_number', 'winner_plays_against_winner_of_match_number',
                    'winner_next_match_number', 'loser_next_match_number', 'round_number', 'round_type', 'bracket_side', 'status', 'venue_id', 'table_number',
                    'scheduled_at', 'started_at', 'finished_at', 'player_1_id', 'player_2_id',
                    'is_player_2_bye', 'player_1_source_match_id', 'player_1_source_result',
                    'player_2_source_match_id', 'player_2_source_result', 'player_1_score',
                    'player_2_score', 'winner_id', 'loser_id', 'created_at', 'updated_at',
                ])
                ->with([
                    'player1:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                    'player1.user:id,name',
                    'player1.country:id,name,iso2,iso3,flag_emoji',
                    'player2:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                    'player2.user:id,name',
                    'player2.country:id,name,iso2,iso3,flag_emoji',
                    'venue:id,name,city',
                ])
                ->orderBy('round_number')
                ->orderBy('match_number'),
        ]);
    }
}
