<?php

namespace App\Services\Player;

use App\Models\Matches\CompetitionMatch;
use App\Models\Player\Player;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PlayerMatchHistoryService
{
    public function list(Player $player, array $filters, bool $public = false): LengthAwarePaginator
    {
        $query = $this->baseQuery($player, $public);

        if (isset($filters['filter'])) {
            match ($filters['filter']) {
                'upcoming' => $query->whereIn('matches.status', ['waiting_for_players', 'ready'])
                    ->where(fn ($schedule) => $schedule->whereNull('matches.scheduled_at')->orWhere('matches.scheduled_at', '>=', now('UTC'))),
                'completed' => $query->where('matches.status', 'completed'),
                'in_progress' => $query->where('matches.status', 'in_progress'),
                'unscheduled' => $query->where('matches.status', 'ready')->whereNull('matches.scheduled_at'),
                default => null,
            };
        }
        if (isset($filters['competition_id'])) {
            $query->where('matches.competition_id', (int) $filters['competition_id']);
        }
        if (isset($filters['game_type'])) {
            $query->whereHas('competition', fn (Builder $competition) => $competition->where('game_type', $filters['game_type']));
        }
        if (isset($filters['opponent_id'])) {
            $query->where(fn ($opponents) => $opponents
                ->where(fn ($slot) => $slot->where('matches.player_1_id', $filters['opponent_id'])->where('matches.player_2_id', $player->id))
                ->orWhere(fn ($slot) => $slot->where('matches.player_2_id', $filters['opponent_id'])->where('matches.player_1_id', $player->id)));
        }
        if (isset($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(fn ($matches) => $matches
                ->whereHas('competition', fn (Builder $competition) => $competition->where('name', 'like', '%'.$search.'%'))
                ->orWhereHas('player1', fn (Builder $opponent) => $opponent->where('id', '!=', $player->id)->where(fn ($name) => $name->where('full_name', 'like', '%'.$search.'%')->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$search.'%'))))
                ->orWhereHas('player2', fn (Builder $opponent) => $opponent->where('id', '!=', $player->id)->where(fn ($name) => $name->where('full_name', 'like', '%'.$search.'%')->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$search.'%')))));
        }

        $sort = $filters['sort'] ?? 'date_desc';
        if ($sort === 'date_asc') {
            $query->orderByRaw('matches.scheduled_at IS NULL')->orderBy('matches.scheduled_at')->orderBy('matches.id');
        } else {
            $query->orderByRaw('matches.scheduled_at IS NULL')->orderByDesc('matches.scheduled_at')->orderByDesc('matches.id');
        }

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 12));
        foreach ($paginator->getCollection() as $match) {
            $match->setAttribute('history_player_id', (int) $player->id);
        }

        return $paginator;
    }

    public function statistics(Player $player, bool $public = false): array
    {
        $base = $this->baseQuery($player, $public)
            ->whereNotNull('matches.player_1_id')
            ->whereNotNull('matches.player_2_id')
            ->whereIn('matches.status', ['ready', 'in_progress', 'completed']);
        $decided = (clone $base)->where('matches.status', 'completed')->whereNotNull('matches.winner_id');
        $total = (int) (clone $base)->count('matches.id');
        $upcoming = (int) (clone $base)->where('matches.status', 'ready')
            ->whereNotNull('matches.scheduled_at')->whereBetween('matches.scheduled_at', [now('UTC'), now('UTC')->addDays(7)])
            ->count('matches.id');
        $wins = (int) (clone $base)->where('matches.status', 'completed')->where('matches.winner_id', $player->id)->count('matches.id');
        $losses = (int) (clone $base)->where('matches.status', 'completed')->where('matches.loser_id', $player->id)->count('matches.id');
        $decidedCount = $wins + $losses;
        $recent = (clone $decided)
            ->with(['competition:id,name,type', 'venue:id,name,city'])
            ->select(['matches.id', 'matches.competition_id', 'matches.venue_id', 'matches.match_number', 'matches.scheduled_at', 'matches.finished_at', 'matches.updated_at', 'matches.winner_id'])
            ->orderByRaw('COALESCE(matches.finished_at, matches.scheduled_at, matches.updated_at) DESC')
            ->orderByDesc('matches.id')->limit(4)->get()
            ->map(fn (CompetitionMatch $match) => [
                'match_id' => (int) $match->id,
                'result' => (int) $match->winner_id === (int) $player->id ? 'W' : 'L',
                'completed_at' => $match->finished_at ?: $match->updated_at,
                'competition' => ['id' => (int) $match->competition->id, 'name' => $match->competition->name, 'type' => $match->competition->type],
            ])->values()->all();

        return [
            'total_matches' => $total,
            'upcoming_matches_next_7_days' => $upcoming,
            'wins' => $wins,
            'losses' => $losses,
            'win_rate' => $decidedCount > 0 ? round(($wins / $decidedCount) * 100, 1) : null,
            'win_rate_denominator' => $decidedCount,
            'recent_form' => $recent,
        ];
    }

    private function baseQuery(Player $player, bool $public): Builder
    {
        $query = CompetitionMatch::query()
            ->select([
                'matches.id', 'matches.competition_id', 'matches.match_number', 'matches.round_number',
                'matches.round_type', 'matches.bracket_side', 'matches.status', 'matches.player_1_id',
                'matches.player_2_id', 'matches.player_1_score', 'matches.player_2_score', 'matches.winner_id',
                'matches.loser_id', 'matches.venue_id', 'matches.table_number', 'matches.scheduled_at',
                'matches.started_at', 'matches.finished_at', 'matches.is_player_2_bye', 'matches.updated_at',
            ])
            ->where(fn ($participants) => $participants->where('matches.player_1_id', $player->id)->orWhere('matches.player_2_id', $player->id))
            ->where('matches.is_player_2_bye', false)
            ->whereHas('competition.registrations', fn (Builder $registration) => $registration
                ->where('user_id', $player->user_id)->where('status', 'approved'))
            ->with([
                'competition:id,type,name,game_type,discipline,timezone,city,country_id,status,visibility',
                'competition.country:id,name,iso2,flag_emoji',
                'player1:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player1.user:id,name', 'player1.country:id,name,iso2,flag_emoji',
                'player2:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player2.user:id,name', 'player2.country:id,name,iso2,flag_emoji',
                'venue:id,name,city',
            ])
            ->withExists(['matchDetails as has_completed_units' => fn (Builder $details) => $details->where('status', 'completed')->whereNull('voided_at')]);

        if ($public) {
            $query->whereHas('competition', fn (Builder $competition) => $competition
                ->where('status', 'published')->where('visibility', 'public'));
        }

        return $query;
    }
}
