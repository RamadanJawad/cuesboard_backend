<?php

namespace App\Services\Organizer;

use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\Registration\CompetitionRegistration;
use App\Models\User;
use App\Models\Venue\Venue;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OrganizerDashboardService
{
    private const COMPETITION_PREVIEW_LIMIT = 5;
    private const UPCOMING_PREVIEW_LIMIT = 6;
    private const JOIN_REQUEST_PREVIEW_LIMIT = 6;
    private const PLAYER_PREVIEW_LIMIT = 6;
    private const VENUE_PREVIEW_LIMIT = 4;

    public function __construct(private readonly OrganizerDashboardMockProvider $mockProvider) {}

    /** @return array<string, mixed> */
    public function getDashboard(User $user): array
    {
        if (!$user->is_organizer || !($organizer = $user->organizer)) {
            throw new AuthorizationException('An Organizer profile is required to view the dashboard.');
        }

        $organizer->load('country:id,name');
        $today = Carbon::now(config('app.timezone'))->toDateString();
        $competitionStats = $this->competitionStats($organizer, $today);
        $registrationStats = $this->registrationStats($organizer);
        $venueCount = $organizer->venues()->count();
        $joinRequests = $this->joinRequestPreview($organizer);
        $matches = $this->mockProvider->matches();
        $mockAttentionItems = $this->mockProvider->attentionItems();
        $actionableCount = $registrationStats['pending'] + $registrationStats['payment_under_review'];
        $mockEnabled = $this->mockProvider->isEnabled();

        $realAttentionItems = $joinRequests->map(fn (CompetitionRegistration $registration) => [
            'id' => 'registration:'.$registration->getKey(),
            'type' => $registration->status === CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW
                ? 'payment_review'
                : 'join_request',
            'title' => $registration->status === CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW
                ? 'Payment proof needs review'
                : 'Join request needs review',
            'description' => $registration->status === CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW
                ? 'Review the submitted payment proof for this registration.'
                : 'Review this Player registration request.',
            'related_entity_type' => 'registration',
            'related_entity_id' => $registration->getKey(),
            'priority' => $registration->status === CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW
                ? 'high'
                : 'normal',
            'created_at' => $registration->created_at,
            'actionable' => true,
            'is_mock' => false,
        ])->all();

        return [
            'organizer' => $organizer,
            'statistics' => [
                'total_competitions' => $competitionStats['total_competitions'],
                'total_tournaments' => $competitionStats['total_tournaments'],
                'total_leagues' => $competitionStats['total_leagues'],
                'upcoming_competitions_count' => $competitionStats['upcoming_competitions_count'],
                'join_requests_count' => $actionableCount,
                'pending_requests_count' => $registrationStats['pending'],
                'payment_reviews_count' => $registrationStats['payment_under_review'],
                'approved_players_count' => $registrationStats['approved_players_count'],
                'matches_count' => $mockEnabled ? count($matches) : null,
                'venues_count' => $venueCount,
            ],
            'tournaments' => [
                'total_count' => $competitionStats['total_tournaments'],
                'items' => $this->competitionPreview($organizer, 'tournament'),
            ],
            'leagues' => [
                'total_count' => $competitionStats['total_leagues'],
                'items' => $this->competitionPreview($organizer, 'league'),
            ],
            'upcoming_competitions' => [
                'total_count' => $competitionStats['upcoming_competitions_count'],
                'items' => $this->upcomingPreview($organizer, $today),
            ],
            'join_requests' => [
                'total_count' => $actionableCount,
                'items' => $joinRequests,
            ],
            'matches' => [
                'total_count' => $mockEnabled ? count($matches) : null,
                'items' => $matches,
            ],
            'players' => [
                'total_count' => $registrationStats['approved_players_count'],
                'items' => $this->approvedPlayerPreview($organizer),
            ],
            'venues' => [
                'total_count' => $venueCount,
                'items' => $this->venuePreview($organizer),
            ],
            'attention_items' => [
                'total_count' => $actionableCount + count($mockAttentionItems),
                'items' => array_merge($realAttentionItems, $mockAttentionItems),
            ],
            'meta' => [
                'sections' => [
                    'organizer' => 'real',
                    'statistics' => $mockEnabled ? 'mixed' : 'real',
                    'tournaments' => 'real',
                    'leagues' => 'real',
                    'upcoming_competitions' => 'real',
                    'join_requests' => 'real',
                    'matches' => $mockEnabled ? 'mock' : 'unavailable',
                    'players' => 'real',
                    'venues' => 'real',
                    'attention_items' => $mockEnabled ? 'mixed' : 'real',
                ],
                'statistics_sources' => [
                    'total_competitions' => 'real',
                    'total_tournaments' => 'real',
                    'total_leagues' => 'real',
                    'upcoming_competitions_count' => 'real',
                    'join_requests_count' => 'real',
                    'pending_requests_count' => 'real',
                    'payment_reviews_count' => 'real',
                    'approved_players_count' => 'real',
                    'matches_count' => $mockEnabled ? 'mock' : 'unavailable',
                    'venues_count' => 'real',
                ],
            ],
        ];
    }

    /** @return array<string, int> */
    private function competitionStats(Organizer $organizer, string $today): array
    {
        $row = DB::table('competitions')
            ->where('organizer_id', $organizer->getKey())
            ->selectRaw('COUNT(*) AS total_competitions')
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'tournament' THEN 1 ELSE 0 END), 0) AS total_tournaments")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'league' THEN 1 ELSE 0 END), 0) AS total_leagues")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'published' AND start_date >= ? THEN 1 ELSE 0 END), 0) AS upcoming_competitions_count", [$today])
            ->first();

        return [
            'total_competitions' => (int) $row->total_competitions,
            'total_tournaments' => (int) $row->total_tournaments,
            'total_leagues' => (int) $row->total_leagues,
            'upcoming_competitions_count' => (int) $row->upcoming_competitions_count,
        ];
    }

    /** @return array<string, int> */
    private function registrationStats(Organizer $organizer): array
    {
        $stats = array_fill_keys(CompetitionRegistration::STATUSES, 0);
        $approvedPlayersCount = 0;

        $rows = DB::table('competition_registrations')
            ->join('competitions', 'competitions.id', '=', 'competition_registrations.competition_id')
            ->where('competitions.organizer_id', $organizer->getKey())
            ->selectRaw('competition_registrations.status, COUNT(*) AS registration_count, COUNT(DISTINCT competition_registrations.user_id) AS unique_player_count')
            ->groupBy('competition_registrations.status')
            ->get();

        foreach ($rows as $row) {
            if (!array_key_exists($row->status, $stats)) {
                continue;
            }
            $stats[$row->status] = (int) $row->registration_count;
            if ($row->status === CompetitionRegistration::STATUS_APPROVED) {
                $approvedPlayersCount = (int) $row->unique_player_count;
            }
        }

        $stats['approved_players_count'] = $approvedPlayersCount;

        return $stats;
    }

    private function competitionPreview(Organizer $organizer, string $type)
    {
        $columns = [
            'id', 'organizer_id', 'type', 'name', 'cover', 'status', 'visibility', 'start_date', 'end_date',
            'game_type', 'discipline', 'format', 'city', 'country_id', 'max_players', 'created_at',
        ];
        if ($type === 'league') {
            $columns[] = 'season_name';
            $columns[] = 'rounds';
            $columns[] = 'primary_venue_id';
        }

        return Competition::query()
            ->select($columns)
            ->where('organizer_id', $organizer->getKey())
            ->where('type', $type)
            ->with([
                'country:id,name',
                'primaryVenue:id,name,city',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::COMPETITION_PREVIEW_LIMIT)
            ->get();
    }

    private function upcomingPreview(Organizer $organizer, string $today)
    {
        return Competition::query()
            ->select([
                'id', 'organizer_id', 'type', 'name', 'cover', 'status', 'discipline', 'city', 'country_id',
                'start_date', 'end_date', 'primary_venue_id',
            ])
            ->where('organizer_id', $organizer->getKey())
            ->where('status', 'published')
            ->whereNotNull('start_date')
            ->where('start_date', '>=', $today)
            ->with([
                'country:id,name',
                'primaryVenue:id,name,city',
            ])
            ->orderBy('start_date')
            ->orderBy('id')
            ->limit(self::UPCOMING_PREVIEW_LIMIT)
            ->get();
    }

    private function joinRequestPreview(Organizer $organizer)
    {
        return CompetitionRegistration::query()
            ->select([
                'id', 'competition_id', 'user_id', 'status', 'entry_fee_amount', 'currency', 'created_at',
            ])
            ->whereHas('competition', fn ($query) => $query->where('organizer_id', $organizer->getKey()))
            ->whereIn('status', [
                CompetitionRegistration::STATUS_PENDING,
                CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW,
            ])
            ->with([
                'competition:id,type,name',
                'user:id',
                'user.player:id,user_id,full_name,image',
            ])
            ->withExists('paymentProof')
            ->orderByRaw("CASE WHEN status = 'payment_under_review' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::JOIN_REQUEST_PREVIEW_LIMIT)
            ->get();
    }

    private function approvedPlayerPreview(Organizer $organizer)
    {
        return Player::query()
            ->select([
                'players.id', 'players.user_id', 'players.full_name', 'players.image', 'players.city', 'players.country_id',
            ])
            ->selectRaw('MAX(competition_registrations.approved_at) AS latest_approved_at')
            ->join('competition_registrations', 'competition_registrations.user_id', '=', 'players.user_id')
            ->join('competitions', 'competitions.id', '=', 'competition_registrations.competition_id')
            ->where('competitions.organizer_id', $organizer->getKey())
            ->where('competition_registrations.status', CompetitionRegistration::STATUS_APPROVED)
            ->groupBy([
                'players.id', 'players.user_id', 'players.full_name', 'players.image', 'players.city', 'players.country_id',
            ])
            ->with('country:id,name')
            ->orderByDesc('latest_approved_at')
            ->orderByDesc('players.id')
            ->limit(self::PLAYER_PREVIEW_LIMIT)
            ->get();
    }

    private function venuePreview(Organizer $organizer)
    {
        return Venue::query()
            ->select(['id', 'organizer_id', 'country_id', 'name', 'city', 'table_count', 'is_active'])
            ->where('organizer_id', $organizer->getKey())
            ->with('country:id,name')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::VENUE_PREVIEW_LIMIT)
            ->get();
    }
}
