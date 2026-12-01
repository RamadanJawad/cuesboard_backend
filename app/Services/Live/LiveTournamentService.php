<?php

namespace App\Services\Live;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class LiveTournamentService
{
    public const PREVIEW_LIMIT = 3;

    public function list(array $filters): LengthAwarePaginator
    {
        $query = Competition::query()
            ->select('competitions.*')
            ->with(['organizer:id,name', 'country:id,iso2'])
            ->with(['matches' => function ($matches): void {
                $this->liveMatchScope($matches->getQuery());
                $matches->with($this->matchPreviewRelations())
                    ->orderByRaw('matches.started_at IS NULL')
                    ->orderByDesc('matches.started_at')
                    ->orderByDesc('matches.id')
                    ->limit(self::PREVIEW_LIMIT);
            }])
            ->where('competitions.status', 'published')
            ->where('competitions.visibility', 'public')
            ->whereHas('matches', fn (Builder $matches) => $this->liveMatchScope($matches))
            ->withCount([
                'matches as live_matches_count' => fn (Builder $matches) => $this->liveMatchScope($matches),
                'registrations as participants_count' => fn (Builder $registrations) => $registrations->where('status', 'approved'),
            ])
            ->addSelect([
                'featured_live_match_id' => CompetitionMatch::query()
                    ->select('matches.id')
                    ->whereColumn('matches.competition_id', 'competitions.id')
                    ->where('matches.status', 'in_progress')
                    ->where('matches.is_player_2_bye', false)
                    ->whereNotNull('matches.player_1_id')
                    ->whereNotNull('matches.player_2_id')
                    ->orderByRaw('matches.started_at IS NULL')
                    ->orderByDesc('matches.started_at')
                    ->orderByDesc('matches.id')
                    ->limit(1),
            ]);

        if (! empty($filters['q'])) {
            $search = trim($filters['q']);
            $query->where(function (Builder $where) use ($search): void {
                $where->where('competitions.name', 'like', "%{$search}%")
                    ->orWhere('competitions.discipline', 'like', "%{$search}%")
                    ->orWhere('competitions.city', 'like', "%{$search}%")
                    ->orWhereHas('organizer', fn (Builder $organizer) => $organizer->where('name', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['discipline'])) {
            $query->where('competitions.discipline', $filters['discipline']);
        }

        if (! empty($filters['country'])) {
            $country = strtoupper($filters['country']);
            $query->whereHas('country', fn (Builder $countries) => $countries->whereRaw('UPPER(iso2) = ?', [$country]));
        }

        match ($filters['sort'] ?? 'starts_at') {
            'participants' => $query->orderByDesc('participants_count')->orderByRaw('competitions.start_date IS NULL')->orderBy('competitions.start_date')->orderBy('competitions.id'),
            'name' => $query->orderBy('competitions.name')->orderBy('competitions.id'),
            default => $query->orderByRaw('competitions.start_date IS NULL')->orderBy('competitions.start_date')->orderBy('competitions.id'),
        };

        return $query->paginate((int) ($filters['per_page'] ?? 10));
    }

    public function listMatchesForTournament(int $competitionId, array $filters): LengthAwarePaginator
    {
        $competition = Competition::query()
            ->whereKey($competitionId)
            ->where('type', 'tournament')
            ->where('status', 'published')
            ->where('visibility', 'public')
            ->firstOrFail();

        $matches = CompetitionMatch::query()->where('competition_id', $competition->id);
        $this->liveMatchScope($matches);

        return $matches
            ->with($this->matchPreviewRelations())
            ->orderByRaw('matches.started_at IS NULL')
            ->orderByDesc('matches.started_at')
            ->orderByDesc('matches.id')
            ->paginate((int) ($filters['per_page'] ?? self::PREVIEW_LIMIT));
    }

    private function liveMatchScope(Builder $query): Builder
    {
        return $query->where('status', 'in_progress')
            ->where('is_player_2_bye', false)
            ->whereNotNull('player_1_id')
            ->whereNotNull('player_2_id');
    }

    private function matchPreviewRelations(): array
    {
        return [
            'competition:id,type,name,game_type,discipline,ruleset,scoring_options,format,win_condition_type,race_to,best_of,break_format,timezone,stream_url',
            'player1:id,user_id,full_name,image,country_id', 'player1.user:id,name', 'player1.country:id,name,iso2,flag_emoji',
            'player2:id,user_id,full_name,image,country_id', 'player2.user:id,name', 'player2.country:id,name,iso2,flag_emoji',
            'venue:id,name,city,country_id', 'venue.country:id,name,iso2',
        ];
    }
}
