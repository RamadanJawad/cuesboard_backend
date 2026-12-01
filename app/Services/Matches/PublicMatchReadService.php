<?php

namespace App\Services\Matches;

use App\Models\Matches\CompetitionMatch;
use App\Models\Matches\MatchShot;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PublicMatchReadService
{
    public function details(int $matchId): CompetitionMatch
    {
        $match = $this->accessibleMatch($matchId);
        $match->load([
            'competition:id,organizer_id,type,name,game_type,discipline,ruleset,scoring_options,timezone,win_condition_type,race_to,best_of,break_format,start_date,end_date,status,visibility',
            'player1.user:id,name', 'player1.country:id,name,iso2,flag_emoji',
            'player2.user:id,name', 'player2.country:id,name,iso2,flag_emoji',
            'winner.user:id,name', 'winner.country:id,name,iso2,flag_emoji',
            'loser.user:id,name', 'loser.country:id,name,iso2,flag_emoji',
            'venue:id,name,city,country_id', 'venue.country:id,name,iso2,flag_emoji',
            'matchDetails' => fn (HasMany $units) => $units
                ->with(['breaker.user:id,name', 'winner.user:id,name'])
                ->withCount('shots')
                ->orderBy('unit_number')->orderBy('id'),
        ])->loadCount([
            'matchDetails as recorded_units_count' => fn (Builder $units) => $units->where('status', 'completed')->whereNull('voided_at'),
            'matchShots as recorded_shots_count',
        ]);

        $match->setAttribute('public_statistics', $this->statistics($match));

        return $match;
    }

    public function gameLogForMatch(int $matchId, array $filters): LengthAwarePaginator
    {
        return $this->gameLog($this->accessibleMatch($matchId), $filters);
    }

    private function accessibleMatch(int $matchId): CompetitionMatch
    {
        $match = CompetitionMatch::query()
            ->with('competition:id,organizer_id,type,status,visibility')
            ->whereKey($matchId)
            ->firstOrFail();

        // Public read routes never use an Organizer ownership bypass to expose private data.
        if ($match->competition->status !== 'published'
            || ! in_array($match->competition->visibility, ['public', 'unlisted'], true)) {
            throw new NotFoundHttpException();
        }

        return $match;
    }

    public function gameLog(CompetitionMatch $match, array $filters): LengthAwarePaginator
    {
        $query = MatchShot::query()
            ->join('match_details as public_log_units', 'public_log_units.id', '=', 'match_shots.match_detail_id')
            ->where('public_log_units.match_id', $match->id)
            ->select('match_shots.*')
            ->with([
                'detail:id,match_id,unit_number,unit_type,breaker_player_id,player_1_points,player_2_points,number_of_units_player_1,number_of_units_player_2,winner_id,finish_type,voided_at,status,win_reason,started_at,finished_at',
                'player:id,user_id,full_name,image',
                'player.user:id,name',
            ]);

        if (! empty($filters['unit_id'])) {
            $unitBelongsToMatch = $match->matchDetails()->whereKey($filters['unit_id'])->exists();
            if (! $unitBelongsToMatch) {
                throw new NotFoundHttpException();
            }
            $query->where('match_detail_id', $filters['unit_id']);
        }

        return $query
            ->orderBy('public_log_units.unit_number')
            ->orderBy('match_shots.shot_number')
            ->orderBy('match_shots.id')
            ->paginate((int) ($filters['per_page'] ?? 50));
    }

    private function statistics(CompetitionMatch $match): array
    {
        $units = $match->matchDetails;
        $officialUnits = $units->whereNull('voided_at');
        $completed = $officialUnits->where('status', 'completed');
        $hasUnitHistory = $officialUnits->isNotEmpty();
        $shotCount = (int) $match->recorded_shots_count;
        $shotStats = null;

        if ($shotCount > 0) {
            $shotStats = DB::table('match_shots')
                ->join('match_details', 'match_details.id', '=', 'match_shots.match_detail_id')
                ->where('match_details.match_id', $match->id)
                ->selectRaw(
                'COUNT(*) as shots_count, SUM(CASE WHEN shot_type = ? THEN 1 ELSE 0 END) as pot_attempts, SUM(CASE WHEN shot_type = ? AND shot_result = ? THEN 1 ELSE 0 END) as successful_pot_attempts, SUM(CASE WHEN shot_type = ? THEN 1 ELSE 0 END) as break_shots, SUM(is_foul) as fouls_count, SUM(balls_potted) as balls_potted, SUM(points_awarded) as points_awarded',
                ['pot_attempt', 'pot_attempt', 'success', 'break']
                )->first();
        }

        $profile = collect(config('disciplines'))->firstWhere('name', $match->competition?->discipline)['scoring_profile'] ?? [];
        $pointsArePartOfResult = in_array($profile['mode'] ?? null, ['point_based', 'frame_based', 'timed_frame'], true)
            || in_array($profile['result_entry'] ?? null, ['manual_unit_points', 'manual_frame_points_or_winner'], true);
        $hasPlayer1Points = $pointsArePartOfResult && $completed->contains(fn ($unit) => $unit->player_1_points !== null);
        $hasPlayer2Points = $pointsArePartOfResult && $completed->contains(fn ($unit) => $unit->player_2_points !== null);

        return [
            'unit_statistics_available' => $hasUnitHistory,
            'recorded_units_count' => $officialUnits->count(),
            'completed_units_count' => $completed->count(),
            'player_1_units_won' => $hasUnitHistory && $match->player_1_id ? $completed->where('winner_id', $match->player_1_id)->count() : null,
            'player_2_units_won' => $hasUnitHistory && $match->player_2_id ? $completed->where('winner_id', $match->player_2_id)->count() : null,
            'unit_points_available' => $hasPlayer1Points || $hasPlayer2Points,
            'player_1_unit_points' => $hasPlayer1Points ? $completed->sum('player_1_points') : null,
            'player_2_unit_points' => $hasPlayer2Points ? $completed->sum('player_2_points') : null,
            'shot_records_available' => $shotCount > 0,
            // The schema does not persist the selected scoring mode or a completeness marker.
            'shot_tracking_completeness' => 'unknown',
            'recorded_shots_count' => $shotCount,
            'shot_statistics' => $shotStats ? [
                'pot_attempts' => (int) $shotStats->pot_attempts,
                'successful_pot_attempts' => (int) $shotStats->successful_pot_attempts,
                'break_shots' => (int) $shotStats->break_shots,
                'fouls_count' => (int) $shotStats->fouls_count,
                'balls_potted' => (int) $shotStats->balls_potted,
                'points_awarded' => (int) $shotStats->points_awarded,
            ] : null,
        ];
    }
}
