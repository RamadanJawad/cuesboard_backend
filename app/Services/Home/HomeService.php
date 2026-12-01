<?php

namespace App\Services\Home;

use App\Models\Competition\Competition;
use App\Models\Player\Player;
use App\Models\Regions\Country;
use App\Services\Article\ArticleService;
use App\Services\Competition\CompetitionService;
use App\Services\Live\LiveMatchService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class HomeService
{
    public function __construct(
        private readonly CompetitionService $competitions,
        private readonly LiveMatchService $liveMatches,
        private readonly ArticleService $articles,
    ) {}

    public function getHome(): array
    {
        $featured = $this->competitions->homeFeaturedTournaments(5);
        $upcoming = $this->competitions->homeUpcomingTournaments(4);

        foreach ($featured->concat($upcoming) as $competition) {
            $competition->setAttribute('home_registration_open', $this->isRegistrationOpen($competition));
        }

        return [
            'stats' => [
                ['key' => 'countries', 'value' => $this->representedCountryCount()],
                ['key' => 'players', 'value' => Player::query()->where('is_placeholder', false)->whereHas('user', fn ($query) => $query->where('is_placeholder', false))->count()],
                ['key' => 'tournaments', 'value' => Competition::query()
                    ->where('type', 'tournament')->where('status', 'published')->where('visibility', 'public')->count()],
            ],
            'live_matches' => $this->liveMatches->listForHome(4),
            'featured_tournaments' => $featured,
            'popular_players' => Player::query()
                ->select([
                    'id',
                    'user_id',
                    'full_name',
                    'image',
                    'country_id',
                    'city',
                    'international_rank',
                    'cue_rank',
                    'billiards_ranking',
                ])
                ->with([
                    'user:id,name',
                    'country:id,name,iso2,flag_emoji',
                ])
                ->whereHas('user')
                ->where('is_placeholder', false)
                ->whereHas('user', fn ($query) => $query->where('is_placeholder', false))
                ->whereNotNull('verified_at')
                ->orderBy('international_rank')
                ->orderBy('id')
                ->limit(5)
                ->get(),
            'latest_news' => $this->articles->latestPublic(3),
            'upcoming_tournaments' => $upcoming,
            'section_status' => [
                'popular_players' => [
                    'available' => true,
                    'selection_basis' => 'international_rank',
                    'is_popularity_metric' => false,
                ],
            ],
        ];
    }

    private function representedCountryCount(): int
    {
        $representedIds = DB::table('players')
            ->join('users', 'users.id', '=', 'players.user_id')
            ->select('country_id')
            ->whereNull('players.deleted_at')
            ->where('players.is_placeholder', false)
            ->where('users.is_placeholder', false)
            ->whereNotNull('country_id')
            ->union(DB::table('competitions')
                ->select('country_id')
                ->where('type', 'tournament')
                ->where('status', 'published')
                ->where('visibility', 'public')
                ->whereNotNull('country_id'));

        return Country::query()
            ->where('is_active', true)
            ->whereIn('id', $representedIds)
            ->pluck('iso2')
            ->filter(fn ($code) => is_string($code) && preg_match('/^[A-Z]{2}$/i', $code) === 1)
            ->map(fn (string $code) => strtoupper($code))
            ->unique()
            ->count();
    }

    private function isRegistrationOpen(Competition $competition): bool
    {
        if ($competition->registration_type !== 'open'
            || in_array($competition->process_status, ['completed', 'cancelled'], true)
            || ($competition->type === 'tournament' && $competition->is_match_generated)) {
            return false;
        }

        try {
            $today = Carbon::now($competition->timezone ?: config('app.timezone'))->toDateString();
        } catch (Throwable) {
            $today = Carbon::now(config('app.timezone'))->toDateString();
        }

        $opens = $competition->registration_start_date?->toDateString();
        $deadline = $competition->registration_deadline?->toDateString();
        if (($opens !== null && $today < $opens) || ($deadline !== null && $today > $deadline)) {
            return false;
        }

        return $competition->max_players === null
            || (int) $competition->approved_players_count < (int) $competition->max_players;
    }
}
