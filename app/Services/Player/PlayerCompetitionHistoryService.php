<?php

namespace App\Services\Player;

use App\Models\Competition\Competition;
use App\Models\Player\Player;
use App\Models\Registration\CompetitionRegistration;
use App\Services\Competition\LeagueCompetitionReadService;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PlayerCompetitionHistoryService
{
    public function __construct(private readonly LeagueCompetitionReadService $leagueReadService) {}

    public function list(Player $player, ?string $type, array $filters, bool $public = false): LengthAwarePaginator
    {
        $query = Competition::query()
            ->select([
                'competitions.id', 'competitions.organizer_id', 'competitions.type', 'competitions.name',
                'competitions.cover', 'competitions.game_type', 'competitions.discipline', 'competitions.format',
                'competitions.city', 'competitions.country_id', 'competitions.start_date', 'competitions.end_date',
                'competitions.timezone', 'competitions.status', 'competitions.process_status',
                'competitions.max_players', 'competitions.entry_fee', 'competitions.currency',
                'competitions.points_system', 'competitions.season_name',
            ])
            ->with(['country:id,name,iso2,flag_emoji', 'organizer:id,name,logo'])
            ->withCount(['registrations as approved_participants_count' => fn ($registrations) => $registrations
                ->where('status', CompetitionRegistration::STATUS_APPROVED)])
            ->withCount(['matches as total_fixtures_count'])
            ->whereHas('registrations', fn ($registrations) => $registrations
                ->where('user_id', $player->user_id)
                ->where('status', CompetitionRegistration::STATUS_APPROVED));

        if ($type !== null) {
            $query->where('competitions.type', $type);
        }
        if ($public) {
            $query->where('competitions.status', 'published')
                ->where('competitions.visibility', 'public');
        } elseif (isset($filters['status'])) {
            $query->where('competitions.status', $filters['status']);
        }
        if (isset($filters['process_status'])) {
            $query->where('competitions.process_status', $filters['process_status']);
        }
        if (isset($filters['search'])) {
            $search = trim($filters['search']);
            $query->where('competitions.name', 'like', '%'.$search.'%');
        }
        if (isset($filters['city'])) {
            $query->where('competitions.city', 'like', '%'.trim($filters['city']).'%');
        }
        if (isset($filters['game_type'])) {
            $query->where('competitions.game_type', $filters['game_type']);
        }

        match ($filters['filter'] ?? 'all') {
            'upcoming' => $query->whereIn('competitions.process_status', ['waiting_registration', 'match_generated']),
            'active', 'live' => $query->where('competitions.process_status', 'in_progress'),
            'past', 'completed' => $query->where('competitions.process_status', 'completed'),
            default => null,
        };

        $query->selectSub($this->playerMatchCountsSubquery((int) $player->id), 'player_matches_count')
            ->selectSub($this->playerMatchCountsSubquery((int) $player->id, 'completed'), 'player_completed_matches_count')
            ->selectSub($this->playerMatchCountsSubquery((int) $player->id, 'upcoming'), 'player_upcoming_matches_count')
            ->selectSub($this->playerMatchCountsSubquery((int) $player->id, 'wins'), 'player_wins_count')
            ->selectSub($this->playerMatchCountsSubquery((int) $player->id, 'losses'), 'player_losses_count');

        if (!$public) {
            $query->selectSub(DB::table('competition_registrations')
                ->select('id')->whereColumn('competition_id', 'competitions.id')
                ->where('user_id', $player->user_id)->where('status', CompetitionRegistration::STATUS_APPROVED)
                ->limit(1), 'player_registration_id')
                ->selectSub(DB::table('competition_registrations')
                    ->select('status')->whereColumn('competition_id', 'competitions.id')
                    ->where('user_id', $player->user_id)->where('status', CompetitionRegistration::STATUS_APPROVED)
                    ->limit(1), 'player_registration_status')
                ->selectSub(DB::table('competition_registrations')
                    ->select('approved_at')->whereColumn('competition_id', 'competitions.id')
                    ->where('user_id', $player->user_id)->where('status', CompetitionRegistration::STATUS_APPROVED)
                    ->limit(1), 'player_approved_at');
        }

        $sort = $filters['sort'] ?? 'date_desc';
        match ($sort) {
            'date_asc' => $query->orderByRaw('competitions.start_date IS NULL')->orderBy('competitions.start_date')->orderBy('competitions.id'),
            'name_asc' => $query->orderBy('competitions.name')->orderBy('competitions.id'),
            'name_desc' => $query->orderByDesc('competitions.name')->orderByDesc('competitions.id'),
            default => $query->orderByRaw('competitions.start_date IS NULL')->orderByDesc('competitions.start_date')->orderByDesc('competitions.id'),
        };

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 12));
        $items = $paginator->getCollection();
        $standingsByCompetition = $this->leagueReadService->standingsForPlayerAcrossCompetitions($items, $player);
        $singleEliminationIds = $items->filter(fn (Competition $competition) =>
            $competition->type === 'tournament'
            && $competition->format === 'single_elimination'
            && $competition->process_status === 'completed')->modelKeys();
        $finalsByCompetition = $singleEliminationIds
            ? DB::table('matches')->whereIn('competition_id', $singleEliminationIds)
                ->where('round_type', 'final')->where('status', 'completed')
                ->whereNotNull('winner_id')
                ->where(fn ($query) => $query->where('winner_id', $player->id)->orWhere('loser_id', $player->id))
                ->get(['competition_id', 'winner_id', 'loser_id'])->keyBy('competition_id')
            : collect();

        foreach ($paginator->getCollection() as $competition) {
            $competition->setAttribute('is_public_history', $public);
            $competition->setAttribute('player_standing', null);
            $competition->setAttribute('player_result', null);

            if ($competition->type === 'league' && $competition->format === 'round_robin') {
                $standing = $standingsByCompetition[(int) $competition->id] ?? null;
                if ($standing) {
                    $competition->setAttribute('player_standing', [
                        'position' => (int) $standing['position'],
                        'played' => (int) $standing['played'],
                        'wins' => (int) $standing['won'],
                        'losses' => (int) $standing['lost'],
                        'points' => (int) $standing['points'],
                        'units_won' => (int) $standing['units_won'],
                        'units_lost' => (int) $standing['units_lost'],
                        'unit_difference' => (int) $standing['unit_difference'],
                        'unit_statistics_complete' => (bool) $standing['unit_statistics_complete'],
                    ]);
                    if ($competition->process_status === 'completed') {
                        $competition->setAttribute('player_result', [
                            'place' => (int) $standing['position'],
                            'outcome' => (int) $standing['position'] === 1 ? 'first_place' : 'ranked',
                            'place_status' => 'final_standing',
                        ]);
                    }
                }
            } elseif ($competition->type === 'tournament'
                && $competition->format === 'single_elimination'
                && $competition->process_status === 'completed') {
                $final = $finalsByCompetition->get($competition->id);
                if ($final && (int) $final->winner_id === (int) $player->id) {
                    $competition->setAttribute('player_result', [
                        'place' => 1, 'outcome' => 'winner', 'place_status' => 'single_elimination_final',
                    ]);
                } elseif ($final && (int) $final->loser_id === (int) $player->id) {
                    $competition->setAttribute('player_result', [
                        'place' => 2, 'outcome' => 'finalist', 'place_status' => 'single_elimination_final',
                    ]);
                }
            }
        }

        return $paginator;
    }

    private function playerMatchCountsSubquery(int $playerId, string $kind = 'all'): Builder
    {
        $query = DB::table('matches')->selectRaw('COUNT(*)')
            ->whereColumn('matches.competition_id', 'competitions.id')
            ->where('matches.is_player_2_bye', false)
            ->whereNotNull('matches.player_1_id')
            ->whereNotNull('matches.player_2_id')
            ->whereIn('matches.status', ['ready', 'in_progress', 'completed'])
            ->where(fn ($players) => $players->where('matches.player_1_id', $playerId)->orWhere('matches.player_2_id', $playerId));

        if ($kind === 'completed') {
            $query->where('matches.status', 'completed')->whereNotNull('matches.winner_id');
        } elseif ($kind === 'upcoming') {
            $query->where('matches.status', 'ready')->whereNotNull('matches.scheduled_at')->where('matches.scheduled_at', '>=', now('UTC'));
        } elseif ($kind === 'wins') {
            $query->where('matches.status', 'completed')->where('matches.winner_id', $playerId);
        } elseif ($kind === 'losses') {
            $query->where('matches.status', 'completed')->where('matches.loser_id', $playerId);
        }

        return $query;
    }
}
