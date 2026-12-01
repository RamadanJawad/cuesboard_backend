<?php

namespace App\Services\Player;

use App\Models\Competition\Competition;
use App\Models\Player\Player;
use App\Models\Registration\CompetitionRegistration;
use App\Services\Competition\LeagueCompetitionReadService;
use Illuminate\Support\Facades\DB;

class PlayerCompetitionSummaryService
{
    public function __construct(
        private readonly PlayerMatchHistoryService $matches,
        private readonly LeagueCompetitionReadService $leagueReadService,
    ) {}

    public function summarize(Player $player, bool $public = false): array
    {
        $participations = DB::table('competitions')
            ->join('competition_registrations', 'competition_registrations.competition_id', '=', 'competitions.id')
            ->where('competition_registrations.user_id', $player->user_id)
            ->where('competition_registrations.status', CompetitionRegistration::STATUS_APPROVED);
        if ($public) {
            $participations->where('competitions.status', 'published')->where('competitions.visibility', 'public');
        }

        $countType = fn (string $type) => (int) (clone $participations)
            ->where('competitions.type', $type)->distinct('competitions.id')->count('competitions.id');
        $countProcess = function (string $type, array $statuses) use ($participations): int {
            return (int) (clone $participations)->where('competitions.type', $type)
                ->whereIn('competitions.process_status', $statuses)
                ->distinct('competitions.id')->count('competitions.id');
        };

        $tournamentWins = (int) DB::table('matches')
            ->join('competitions', 'competitions.id', '=', 'matches.competition_id')
            ->join('competition_registrations', function ($join) use ($player): void {
                $join->on('competition_registrations.competition_id', '=', 'competitions.id')
                    ->where('competition_registrations.user_id', '=', $player->user_id)
                    ->where('competition_registrations.status', '=', CompetitionRegistration::STATUS_APPROVED);
            })
            ->where('matches.winner_id', $player->id)
            ->where('matches.status', 'completed')
            ->where('matches.round_type', 'final')
            ->where('competitions.type', 'tournament')
            ->where('competitions.format', 'single_elimination')
            ->where('competitions.process_status', 'completed')
            ->when($public, fn ($query) => $query->where('competitions.status', 'published')->where('competitions.visibility', 'public'))
            ->distinct('competitions.id')->count('competitions.id');

        $leagueRows = (clone $participations)->where('competitions.type', 'league')
            ->select('competitions.id')->distinct()->pluck('competitions.id');
        $leagueCompetitions = Competition::query()->whereIn('id', $leagueRows)->get();
        $leagueStandings = $this->leagueReadService->standingsForPlayerAcrossCompetitions($leagueCompetitions, $player);
        $leagueWins = 0;
        $activePositions = [];
        foreach ($leagueCompetitions as $competition) {
            $standing = $leagueStandings[(int) $competition->id] ?? null;
            if (!$standing) {
                continue;
            }
            if ($competition->process_status === 'completed' && (int) $standing['position'] === 1) {
                $leagueWins++;
            }
            if ($competition->process_status === 'in_progress') {
                $activePositions[] = [
                    'competition_id' => (int) $competition->id,
                    'competition_name' => $competition->name,
                    'position' => (int) $standing['position'],
                ];
            }
        }

        $tournamentMatches = DB::table('matches')
            ->join('competitions', 'competitions.id', '=', 'matches.competition_id')
            ->join('competition_registrations', function ($join) use ($player): void {
                $join->on('competition_registrations.competition_id', '=', 'competitions.id')
                    ->where('competition_registrations.user_id', '=', $player->user_id)
                    ->where('competition_registrations.status', '=', CompetitionRegistration::STATUS_APPROVED);
            })
            ->where('competitions.type', 'tournament')
            ->where('matches.is_player_2_bye', false)
            ->whereNotNull('matches.player_1_id')->whereNotNull('matches.player_2_id')
            ->whereIn('matches.status', ['ready', 'in_progress', 'completed'])
            ->where(fn ($query) => $query->where('matches.player_1_id', $player->id)->orWhere('matches.player_2_id', $player->id));
        if ($public) {
            $tournamentMatches->where('competitions.status', 'published')->where('competitions.visibility', 'public');
        }

        $summary = [
            'tournaments' => [
                'joined' => $countType('tournament'),
                'upcoming' => $countProcess('tournament', ['waiting_registration', 'match_generated']),
                'wins' => $tournamentWins,
                'wins_definition' => 'Completed single-elimination final wins only; double-elimination winners are not labeled overall champions.',
                'total_matches' => (int) (clone $tournamentMatches)->count('matches.id'),
            ],
            'leagues' => [
                'joined' => $countType('league'),
                'active' => $countProcess('league', ['in_progress']),
                'upcoming_matches_next_7_days' => $this->upcomingLeagueMatchesCount($player, $public),
                'wins' => $leagueWins,
                'current_position' => $activePositions ? min(array_column($activePositions, 'position')) : null,
                'current_position_strategy' => 'Best position among currently in-progress approved Leagues; see current_position_leagues for the source competitions.',
                'current_position_leagues' => $activePositions,
            ],
            'matches' => $this->matches->statistics($player, $public),
        ];

        if (!$public) {
            $summary['tournaments']['pending_join_requests'] = (int) DB::table('competition_registrations')
                ->join('competitions', 'competitions.id', '=', 'competition_registrations.competition_id')
                ->where('competition_registrations.user_id', $player->user_id)
                ->where('competition_registrations.status', CompetitionRegistration::STATUS_PENDING)
                ->where('competitions.type', 'tournament')->count();
        }

        return $summary;
    }

    private function upcomingLeagueMatchesCount(Player $player, bool $public): int
    {
        return (int) DB::table('matches')
            ->join('competitions', 'competitions.id', '=', 'matches.competition_id')
            ->join('competition_registrations', function ($join) use ($player): void {
                $join->on('competition_registrations.competition_id', '=', 'competitions.id')
                    ->where('competition_registrations.user_id', '=', $player->user_id)
                    ->where('competition_registrations.status', '=', CompetitionRegistration::STATUS_APPROVED);
            })
            ->where('competitions.type', 'league')
            ->where('matches.status', 'ready')
            ->whereNotNull('matches.scheduled_at')
            ->whereBetween('matches.scheduled_at', [now('UTC'), now('UTC')->addDays(7)])
            ->where('matches.is_player_2_bye', false)
            ->whereNotNull('matches.player_1_id')->whereNotNull('matches.player_2_id')
            ->where(fn ($query) => $query->where('matches.player_1_id', $player->id)->orWhere('matches.player_2_id', $player->id))
            ->when($public, fn ($query) => $query->where('competitions.status', 'published')->where('competitions.visibility', 'public'))
            ->count();
    }
}
