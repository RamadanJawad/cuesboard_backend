<?php

namespace App\Services\Live;

use App\Models\Matches\CompetitionMatch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class LiveMatchService
{
    public function listForHome(int $limit = 4)
    {
        return CompetitionMatch::query()
            ->with([
                'competition:id,type,name,cover,game_type,discipline,scoring_options,win_condition_type,race_to,best_of',
                'player1:id,user_id,full_name,image,country_id', 'player1.user:id,name', 'player1.country:id,iso2',
                'player2:id,user_id,full_name,image,country_id', 'player2.user:id,name', 'player2.country:id,iso2',
            ])
            ->where('status', 'in_progress')
            ->where('is_player_2_bye', false)
            ->whereHas('competition', fn (Builder $competition) => $competition
                ->where('status', 'published')->where('visibility', 'public'))
            ->orderByRaw('started_at IS NULL')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function findPublicLive(int $matchId): CompetitionMatch
    {
        return CompetitionMatch::query()
            ->with([
                'competition:id,organizer_id,type,name,game_type,discipline,scoring_options,timezone,win_condition_type,race_to,best_of,break_format,stream_url,status,visibility',
                'competition.organizer:id,name',
                'competition.country:id,iso2',
                'player1.user:id,name', 'player1.country:id,name,iso2,flag_emoji',
                'player2.user:id,name', 'player2.country:id,name,iso2,flag_emoji',
                'venue:id,name,city,country_id', 'venue.country:id,name,iso2',
            ])
            ->withCount([
                'matchDetails as recorded_units_count' => fn (Builder $units) => $units->where('status', 'completed')->whereNull('voided_at'),
                'matchShots as recorded_shots_count',
            ])
            ->whereKey($matchId)
            ->where('status', 'in_progress')
            ->where('is_player_2_bye', false)
            ->whereHas('competition', fn (Builder $competition) => $competition
                ->where('status', 'published')->where('visibility', 'public'))
            ->firstOrFail();
    }

    public function statistics(CompetitionMatch $match): array
    {
        $unitQuery = $match->matchDetails();
        $completedUnits = (clone $unitQuery)->where('status', 'completed')->whereNull('voided_at')->count();
        $points = (clone $unitQuery)->where('status', 'completed')->whereNull('voided_at')->selectRaw(
            'SUM(player_1_points) as player_1_points, SUM(player_2_points) as player_2_points'
        )->first();
        $hasPoints = (clone $unitQuery)->where('status', 'completed')->whereNull('voided_at')
            ->where(fn ($query) => $query->whereNotNull('player_1_points')->orWhereNotNull('player_2_points'))
            ->exists();

        $shotCount = (int) $match->recorded_shots_count;
        $shotStats = null;
        if ($shotCount > 0) {
            $shotStats = $match->matchShots()->selectRaw(
                'COUNT(*) as shots_count, SUM(CASE WHEN shot_type = ? AND shot_result = ? THEN 1 ELSE 0 END) as successful_pot_attempts, SUM(is_foul) as fouls_count, SUM(balls_potted) as balls_potted, SUM(points_awarded) as points_awarded',
                ['pot_attempt', 'success']
            )->first();
        }

        return [
            'completed_units_count' => $completedUnits,
            'unit_points' => $hasPoints ? [
                'player_1' => $points->player_1_points === null ? null : (int) $points->player_1_points,
                'player_2' => $points->player_2_points === null ? null : (int) $points->player_2_points,
            ] : null,
            'shot_statistics_available' => $shotCount > 0,
            'shot_statistics' => $shotStats ? [
                'recorded_shots_count' => (int) $shotStats->shots_count,
                'successful_pot_attempts' => (int) $shotStats->successful_pot_attempts,
                'fouls_count' => (int) $shotStats->fouls_count,
                'balls_potted' => (int) $shotStats->balls_potted,
                'points_awarded' => (int) $shotStats->points_awarded,
            ] : null,
        ];
    }

    public function gameLog(CompetitionMatch $match, int $perPage): LengthAwarePaginator
    {
        return $match->matchDetails()
            ->with(['breaker.user:id,name', 'winner.user:id,name', 'shots' => fn ($shots) => $shots->orderBy('shot_number')->orderBy('id')])
            ->orderBy('unit_number')->orderBy('id')
            ->paginate($perPage);
    }

    public function headToHead(CompetitionMatch $match, int $perPage): array
    {
        $player1 = $match->player_1_id;
        $player2 = $match->player_2_id;
        $base = CompetitionMatch::query()
            ->where('status', 'completed')
            ->where('id', '<>', $match->id)
            ->whereHas('competition', fn (Builder $competition) => $competition
                ->where('status', 'published')->where('visibility', 'public'))
            ->whereNotNull('player_1_id')->whereNotNull('player_2_id')
            ->where(function (Builder $query) use ($player1, $player2): void {
                $query->where(fn (Builder $sameOrder) => $sameOrder->where('player_1_id', $player1)->where('player_2_id', $player2))
                    ->orWhere(fn (Builder $reverse) => $reverse->where('player_1_id', $player2)->where('player_2_id', $player1));
            });

        $totals = (clone $base)->selectRaw(
            'COUNT(*) as total, SUM(CASE WHEN winner_id = ? THEN 1 ELSE 0 END) as player_1_wins, SUM(CASE WHEN winner_id = ? THEN 1 ELSE 0 END) as player_2_wins',
            [$player1, $player2]
        )->first();

        $history = $base->with([
            'competition:id,name,type,discipline,start_date',
            'player1.user:id,name', 'player1.country:id,name,iso2,flag_emoji',
            'player2.user:id,name', 'player2.country:id,name,iso2,flag_emoji',
        ])->withExists(['matchDetails as has_completed_units' => fn (Builder $units) => $units->where('status', 'completed')->whereNull('voided_at')])
            ->orderByDesc('finished_at')->orderByDesc('id')->paginate($perPage);

        return [
            'players' => ['player_1_id' => $player1, 'player_2_id' => $player2],
            'total_matches' => (int) $totals->total,
            'player_1_wins' => (int) $totals->player_1_wins,
            'player_2_wins' => (int) $totals->player_2_wins,
            'history' => $history,
        ];
    }
}
