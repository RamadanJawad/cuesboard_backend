<?php

namespace App\Services\Competition;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\Player\Player;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class LeagueCompetitionReadService
{
    public function standings(?User $user, Competition $competition, array $filters = []): array
    {
        $this->authorizeLeagueView($user, $competition);
        $pointsSystem = $competition->points_system;
        if (!is_array($pointsSystem) || !isset($pointsSystem['win'], $pointsSystem['loss'])) {
            throw ValidationException::withMessages(['points_system' => 'The League points system is not configured.']);
        }

        $rows = $this->buildStandingsRows($competition, $pointsSystem);

        return [
            'competition' => [
                'id' => (int) $competition->id,
                'type' => $competition->type,
                'name' => $competition->name,
                'process_status' => $competition->process_status,
                'rounds' => $competition->rounds,
                'points_system' => $pointsSystem,
            ],
            'standings' => $this->paginateArray($rows, $filters),
        ];
    }

    /** Return the same authoritative standings row used by the League standings API. */
    public function standingForPlayer(Competition $competition, Player $player): ?array
    {
        if ($competition->type !== 'league' || $competition->format !== 'round_robin') {
            return null;
        }
        if (!$competition->registrations()
            ->where('user_id', $player->user_id)
            ->where('status', 'approved')
            ->exists()) {
            return null;
        }

        $pointsSystem = $competition->points_system;
        if (!is_array($pointsSystem) || !isset($pointsSystem['win'], $pointsSystem['loss'])) {
            return null;
        }

        return collect($this->buildStandingsRows($competition, $pointsSystem))
            ->first(fn (array $standing): bool => (int) ($standing['player']['id'] ?? 0) === (int) $player->id);
    }

    /** @param iterable<Competition> $competitions @return array<int, array<string, mixed>> keyed by competition id */
    public function standingsForPlayerAcrossCompetitions(iterable $competitions, Player $player): array
    {
        $competitions = collect($competitions)->filter(fn (Competition $competition) =>
            $competition->type === 'league' && $competition->format === 'round_robin');
        if ($competitions->isEmpty()) {
            return [];
        }

        $competitionIds = $competitions->pluck('id')->all();
        $registrationRows = DB::table('competition_registrations')
            ->join('players', 'players.user_id', '=', 'competition_registrations.user_id')
            ->whereIn('competition_registrations.competition_id', $competitionIds)
            ->where('competition_registrations.status', 'approved')
            ->select('competition_registrations.competition_id', 'players.id as player_id', 'players.user_id')
            ->get();
        $players = Player::query()
            ->whereIn('id', $registrationRows->pluck('player_id')->unique())
            ->with(['user:id,name', 'country:id,name,iso2,flag_emoji'])
            ->get()->keyBy('id');
        $completedMatches = CompetitionMatch::query()
            ->whereIn('competition_id', $competitionIds)
            ->where('round_type', 'regular_round')
            ->where('status', 'completed')
            ->whereNotNull('player_1_id')->whereNotNull('player_2_id')->whereNotNull('winner_id')
            ->withExists(['matchDetails as has_completed_units' => fn (Builder $query) => $query->where('status', 'completed')->whereNull('voided_at')])
            ->get(['id', 'competition_id', 'player_1_id', 'player_2_id', 'player_1_score', 'player_2_score', 'winner_id'])
            ->groupBy('competition_id');

        $playersByCompetition = $registrationRows->groupBy('competition_id');
        $result = [];
        foreach ($competitions as $competition) {
            $pointsSystem = $competition->points_system;
            if (!is_array($pointsSystem) || !isset($pointsSystem['win'], $pointsSystem['loss'])) {
                continue;
            }
            $approvedPlayers = $playersByCompetition->get($competition->id, collect())
                ->map(fn ($row) => $players->get($row->player_id))->filter()->values();
            $rows = $this->calculateStandingsRows(
                $approvedPlayers,
                $completedMatches->get($competition->id, collect()),
                $pointsSystem,
            );
            $standing = collect($rows)->first(fn (array $row) => (int) $row['player']['id'] === (int) $player->id);
            if ($standing) {
                $result[(int) $competition->id] = $standing;
            }
        }

        return $result;
    }

    private function buildStandingsRows(Competition $competition, array $pointsSystem): array
    {
        $players = $this->approvedPlayers($competition);
        $completedMatches = $competition->matches()
            ->select([
                'id', 'player_1_id', 'player_2_id', 'player_1_score', 'player_2_score', 'winner_id',
            ])
            ->where('round_type', 'regular_round')
            ->where('status', 'completed')
            ->whereNotNull('player_1_id')
            ->whereNotNull('player_2_id')
            ->whereNotNull('winner_id')
            ->withExists(['matchDetails as has_completed_units' => fn (Builder $query) => $query->where('status', 'completed')->whereNull('voided_at')])
            ->get();

        return $this->calculateStandingsRows($players, $completedMatches, $pointsSystem);
    }

    private function calculateStandingsRows(iterable $players, iterable $completedMatches, array $pointsSystem): array
    {
        $stats = [];
        foreach ($players as $player) {
            $stats[$player->id] = [
                'player_id' => (int) $player->id,
                'player' => [
                    'id' => (int) $player->id,
                    'name' => $player->full_name ?: $player->user?->name,
                    'image' => $player->image,
                    'city' => $player->city,
                    'country' => $player->country ? [
                        'id' => $player->country->id,
                        'name' => $player->country->name,
                        'iso2' => $player->country->iso2,
                        'flag_emoji' => $player->country->flag_emoji,
                    ] : null,
                    'international_rank' => $player->international_rank ?? 0,
                    'cue_rank' => $player->cue_rank ?? 0,
                    'billiards_ranking' => (int) ($player->billiards_ranking ?? 0),
                ],
                'played' => 0,
                'won' => 0,
                'lost' => 0,
                'points' => 0,
                'units_won' => 0,
                'units_lost' => 0,
                'scored_matches' => 0,
                'unscored_completed_matches' => 0,
            ];
        }

        foreach ($completedMatches as $match) {
            $player1 = (int) $match->player_1_id;
            $player2 = (int) $match->player_2_id;
            $winner = (int) $match->winner_id;
            if (!isset($stats[$player1], $stats[$player2]) || !in_array($winner, [$player1, $player2], true)) {
                continue;
            }
            $loser = $winner === $player1 ? $player2 : $player1;
            $stats[$player1]['played']++;
            $stats[$player2]['played']++;
            $stats[$winner]['won']++;
            $stats[$winner]['points'] += (int) $pointsSystem['win'];
            $stats[$loser]['lost']++;
            $stats[$loser]['points'] += (int) $pointsSystem['loss'];

            if ($match->has_completed_units) {
                $stats[$player1]['scored_matches']++;
                $stats[$player2]['scored_matches']++;
                $stats[$player1]['units_won'] += (int) $match->player_1_score;
                $stats[$player1]['units_lost'] += (int) $match->player_2_score;
                $stats[$player2]['units_won'] += (int) $match->player_2_score;
                $stats[$player2]['units_lost'] += (int) $match->player_1_score;
            } else {
                $stats[$player1]['unscored_completed_matches']++;
                $stats[$player2]['unscored_completed_matches']++;
            }
        }

        $rows = array_values($stats);
        usort($rows, static function (array $a, array $b): int {
            return ($b['points'] <=> $a['points'])
                ?: (($b['units_won'] - $b['units_lost']) <=> ($a['units_won'] - $a['units_lost']))
                ?: ($b['units_won'] <=> $a['units_won'])
                ?: ($a['player_id'] <=> $b['player_id']);
        });

        foreach ($rows as $index => &$row) {
            $row['position'] = $index + 1;
            $row['unit_difference'] = $row['units_won'] - $row['units_lost'];
            $row['unit_statistics_complete'] = $row['unscored_completed_matches'] === 0;
            unset($row['player_id']);
            $row['player_id'] = $row['player']['id'];
        }
        unset($row);

        return $rows;
    }

    public function matches(?User $user, Competition $competition, array $filters = []): LengthAwarePaginator
    {
        $this->authorizeCompetitionView($user, $competition);
        $query = $competition->matches()
            ->select([
                'id', 'competition_id', 'match_number', 'round_number', 'round_type', 'bracket_side', 'status',
                'player_1_id', 'player_2_id', 'player_1_score', 'player_2_score', 'winner_id', 'loser_id',
                'venue_id', 'table_number', 'scheduled_at', 'winner_next_match_number', 'loser_next_match_number',
                'player_1_source_match_id', 'player_1_source_result', 'player_2_source_match_id', 'player_2_source_result',
            ])
            ->with([
                'player1:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player1.user:id,name', 'player1.country:id,name,iso2,flag_emoji',
                'player2:id,user_id,full_name,image,city,country_id,international_rank,cue_rank,billiards_ranking',
                'player2.user:id,name', 'player2.country:id,name,iso2,flag_emoji',
                'venue:id,name,city',
                'competition:id,timezone',
            ]);
        $query->withExists(['matchDetails as has_completed_units' => fn (Builder $builder) => $builder->where('status', 'completed')->whereNull('voided_at')]);

        if (isset($filters['round_number'])) {
            $query->where('round_number', (int) $filters['round_number']);
        }

        return $query->orderBy('round_number')->orderBy('match_number')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20));
    }

    public function players(?User $user, Competition $competition, array $filters = []): LengthAwarePaginator
    {
        $this->authorizeCompetitionView($user, $competition);
        $playerUserIds = $competition->registrations()
            ->select('user_id')
            ->where('status', 'approved');

        return Player::query()
            ->whereIn('user_id', $playerUserIds)
            ->with(['user:id,name', 'country:id,name,iso2,flag_emoji'])
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20));
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Player> */
    private function approvedPlayers(Competition $competition)
    {
        $userIds = $competition->registrations()
            ->select('user_id')
            ->where('status', 'approved')
            ->orderByRaw('COALESCE(approved_at, created_at)')
            ->orderBy('id');

        return Player::query()
            ->whereIn('user_id', $userIds)
            ->with(['user:id,name', 'country:id,name,iso2,flag_emoji'])
            ->orderBy('id')
            ->get();
    }

    private function authorizeLeagueView(?User $user, Competition $competition): void
    {
        if ($competition->type !== 'league' || $competition->format !== 'round_robin') {
            throw new NotFoundHttpException();
        }
        Gate::forUser($user)->authorize('view', $competition);
    }

    private function authorizeCompetitionView(?User $user, Competition $competition): void
    {
        Gate::forUser($user)->authorize('view', $competition);
    }

    private function paginateArray(array $items, array $filters): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 50);
        $page = max((int) ($filters['page'] ?? 1), 1);

        return new LengthAwarePaginator(
            array_slice($items, ($page - 1) * $perPage, $perPage),
            count($items),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'page'],
        );
    }
}
