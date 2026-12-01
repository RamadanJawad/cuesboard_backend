<?php

namespace App\Services\Player;

use App\Models\Competition\Competition;
use App\Models\Player\Player;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PlayerParticipationService
{
    public function listPublicParticipations(int $playerId, array $filters): LengthAwarePaginator
    {
        $player = Player::query()->select(['id', 'user_id'])->findOrFail($playerId);

        $query = Competition::query()
            ->select([
                'competitions.id', 'competitions.type', 'competitions.name', 'competitions.cover',
                'competitions.start_date', 'competitions.end_date', 'competitions.status',
                'competitions.city', 'competitions.country_id', 'competitions.discipline',
            ])
            ->with('country:id,name')
            ->where('competitions.status', 'published')
            ->where('competitions.visibility', 'public')
            ->whereHas('registrations', fn ($registrations) => $registrations
                ->where('user_id', $player->user_id)
                ->where('status', 'approved'));

        if (isset($filters['type'])) {
            $query->where('competitions.type', $filters['type']);
        }

        return $query->orderByDesc('competitions.start_date')
            ->orderByDesc('competitions.id')
            ->paginate((int) ($filters['per_page'] ?? 12));
    }

    /** @return array{tournaments: int, leagues: int} */
    public function publicParticipationCounts(Player $player): array
    {
        $counts = DB::table('competitions')
            ->join('competition_registrations', 'competition_registrations.competition_id', '=', 'competitions.id')
            ->where('competition_registrations.user_id', $player->user_id)
            ->where('competition_registrations.status', 'approved')
            ->where('competitions.status', 'published')
            ->where('competitions.visibility', 'public')
            ->select('competitions.type')
            ->selectRaw('COUNT(DISTINCT competitions.id) as aggregate')
            ->groupBy('competitions.type')
            ->pluck('aggregate', 'type');

        return [
            'tournaments' => (int) ($counts['tournament'] ?? 0),
            'leagues' => (int) ($counts['league'] ?? 0),
        ];
    }
}
