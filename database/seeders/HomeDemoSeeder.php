<?php

namespace Database\Seeders;

use App\Models\Article\Article;
use App\Models\Article\ArticleCategory;
use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\Regions\Country;
use App\Models\Registration\CompetitionRegistration;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HomeDemoSeeder extends Seeder
{
    private const ASSET_PATH = 'home-demo/';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Home demo content is restricted to local and testing environments.');

            return;
        }

        DB::transaction(function (): void {
            $countries = [
                'US' => $this->country('US', 'United States', 'USA'),
                'GB' => $this->country('GB', 'United Kingdom', 'GBR'),
                'NL' => $this->country('NL', 'Netherlands', 'NLD'),
                'JP' => $this->country('JP', 'Japan', 'JPN'),
            ];

            $organizerUser = $this->demoUser(
                'home.demo.organizer@cuearena.test',
                'CueBoard Showcase Series',
                organizer: true,
            );
            $organizer = Organizer::withTrashed()->updateOrCreate(
                ['user_id' => $organizerUser->getKey()],
                [
                    'country_id' => $countries['GB']->getKey(),
                    'name' => 'CueBoard Showcase Series',
                    'email' => 'home.demo.organizer@cuearena.test',
                    'phone' => '+10000000001',
                    'logo' => 'organizers/kNNrmadEC52ovapcyCAEJScLYrbyB1FKi3xjHIxW.png',
                    'tournaments' => 3,
                    'leagues' => 0,
                    'established_at' => 2018,
                ],
            );
            $organizer->restore();

            $players = [
                $this->demoPlayer(
                    'home.demo.player.nico@cuearena.test',
                    'Nico Vale',
                    $countries['US'],
                    'Portland',
                    1,
                    4,
                    self::ASSET_PATH.'player-nico.webp',
                    'male',
                ),
                $this->demoPlayer(
                    'home.demo.player.mara@cuearena.test',
                    'Mara Quinn',
                    $countries['GB'],
                    'Bristol',
                    2,
                    7,
                    self::ASSET_PATH.'player-mara.webp',
                    'female',
                ),
                $this->demoPlayer(
                    'home.demo.player.kai@cuearena.test',
                    'Kai Mori',
                    $countries['JP'],
                    'Osaka',
                    3,
                    11,
                    self::ASSET_PATH.'player-kai.webp',
                    'male',
                ),
                $this->demoPlayer(
                    'home.demo.player.jordan@cuearena.test',
                    'Jordan Reed',
                    $countries['US'],
                    'Seattle',
                    4,
                    15,
                    self::ASSET_PATH.'player-jordan.webp',
                    'male',
                ),
            ];

            $today = now()->startOfDay();
            $competitions = [];
            foreach ($this->competitionDefinitions($today) as $definition) {
                $country = $countries[$definition['country']];
                $competition = Competition::query()->updateOrCreate(
                    [
                        'organizer_id' => $organizer->getKey(),
                        'name' => $definition['name'],
                    ],
                    [
                        'type' => 'tournament',
                        'description' => $definition['description'],
                        'cover' => self::ASSET_PATH.$definition['cover'],
                        'country_id' => $country->getKey(),
                        'city' => $definition['city'],
                        'visibility' => 'public',
                        'status' => 'published',
                        'process_status' => $definition['process_status'],
                        'is_featured' => true,
                        'is_match_generated' => $definition['is_match_generated'],
                        'game_type' => 'Pool',
                        'discipline' => $definition['discipline'],
                        'ruleset' => 'World Pool Rules',
                        'format' => 'single_elimination',
                        'win_condition_type' => 'race_to',
                        'race_to' => 7,
                        'handicap' => false,
                        'break_format' => 'Alternate Break',
                        'max_players' => 64,
                        'start_date' => $definition['start_date'],
                        'end_date' => $definition['end_date'],
                        'registration_start_date' => $definition['registration_start_date'],
                        'registration_deadline' => $definition['registration_deadline'],
                        'timezone' => 'UTC',
                        'first_match_time' => '10:00:00',
                        'checkout_time' => '22:00:00',
                        'registration_type' => 'open',
                        'approval_required' => false,
                        'entry_fee' => $definition['entry_fee'],
                        'prize_pool' => $definition['prize_pool'],
                        'currency' => $definition['currency'],
                        'published_at' => now(),
                    ],
                );
                $competitions[$definition['key']] = $competition;

                foreach ($players as $player) {
                    CompetitionRegistration::query()->updateOrCreate(
                        [
                            'competition_id' => $competition->getKey(),
                            'user_id' => $player->user_id,
                        ],
                        [
                            'status' => CompetitionRegistration::STATUS_APPROVED,
                            'entry_fee_amount' => $definition['entry_fee'],
                            'currency' => $definition['currency'],
                            'approved_at' => now(),
                            'reviewed_at' => now(),
                            'reviewed_by' => $organizerUser->getKey(),
                        ],
                    );
                }
            }

            $liveCompetition = $competitions['live'];
            foreach ([
                [1, 0, 1, 4, 3, 'Table 1', 40],
                [2, 2, 3, 2, 1, 'Table 2', 25],
            ] as [$matchNumber, $player1Index, $player2Index, $score1, $score2, $table, $startedMinutesAgo]) {
                CompetitionMatch::query()->updateOrCreate(
                    [
                        'competition_id' => $liveCompetition->getKey(),
                        'match_number' => $matchNumber,
                    ],
                    [
                        'round_number' => 1,
                        'round_type' => 'quarter_final',
                        'status' => 'in_progress',
                        'player_1_id' => $players[$player1Index]->getKey(),
                        'player_2_id' => $players[$player2Index]->getKey(),
                        'player_1_score' => $score1,
                        'player_2_score' => $score2,
                        'is_player_2_bye' => false,
                        'table_number' => $table,
                        'scheduled_at' => now()->subMinutes($startedMinutesAgo + 20),
                        'started_at' => now()->subMinutes($startedMinutesAgo),
                    ],
                );
            }

            (new ArticleCategorySeeder())->run();
            $categories = ArticleCategory::query()->whereIn('slug', [
                'tournament-news', 'player-stories', 'community',
            ])->get()->keyBy('slug');

            foreach ($this->articleDefinitions($categories, $competitions, $players) as $article) {
                Article::withTrashed()->updateOrCreate(
                    ['slug' => $article['slug']],
                    $article,
                )->restore();
            }
        });

        $this->command?->info('Seeded generic CueBoard Home demo content: tournaments, live matches, player cards, articles, and image assets.');
    }

    private function country(string $iso2, string $name, string $iso3): Country
    {
        return Country::query()->firstOrCreate(
            ['iso2' => $iso2],
            ['name' => $name, 'iso3' => $iso3, 'is_active' => true],
        );
    }

    private function demoUser(string $email, string $name, bool $organizer = false): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $isNew = ! $user->exists;
        $user->name = $name;
        $user->type = 'user';
        $user->status = 'ACTIVE';
        $user->email_verified_at ??= now();
        $user->player_profile_complete = ! $organizer;
        $user->organizer_profile_complete = $organizer;
        $user->is_organizer = $organizer;
        if ($isNew) {
            $user->password = 'HomeDemoOnly123!';
        }
        $user->save();

        return $user;
    }

    private function demoPlayer(
        string $email,
        string $name,
        Country $country,
        string $city,
        int $internationalRank,
        int $cueRank,
        string $image,
        string $gender,
    ): Player {
        $user = $this->demoUser($email, $name);
        $player = Player::withTrashed()->updateOrCreate(
            ['user_id' => $user->getKey()],
            [
                'full_name' => $name,
                'country_id' => $country->getKey(),
                'city' => $city,
                'playing_status' => 'pro',
                'gender' => $gender,
                'image' => $image,
                'international_rank' => $internationalRank,
                'cue_rank' => $cueRank,
            ],
        );
        $player->restore();

        return $player;
    }

    private function competitionDefinitions($today): array
    {
        return [
            [
                'key' => 'live',
                'name' => 'Global 9-Ball Open',
                'description' => 'A premium international 9-ball showcase featuring a focused field and a live quarter-final.',
                'country' => 'US',
                'city' => 'Portland',
                'discipline' => '9-Ball',
                'cover' => 'global-open.webp',
                'start_date' => $today->copy()->subDay()->toDateString(),
                'end_date' => $today->copy()->addDay()->toDateString(),
                'registration_start_date' => $today->copy()->subDays(30)->toDateString(),
                'registration_deadline' => $today->copy()->subDays(2)->toDateString(),
                'process_status' => 'in_progress',
                'is_match_generated' => true,
                'entry_fee' => 50,
                'currency' => 'USD',
                'prize_pool' => 12000,
            ],
            [
                'key' => 'international',
                'name' => 'International 10-Ball Classic',
                'description' => 'A polished 10-ball tournament bringing a competitive international field together for a week of play.',
                'country' => 'NL',
                'city' => 'Rotterdam',
                'discipline' => '10-Ball',
                'cover' => 'blue-table-masters.webp',
                'start_date' => $today->copy()->addDays(7)->toDateString(),
                'end_date' => $today->copy()->addDays(10)->toDateString(),
                'registration_start_date' => $today->copy()->subDays(10)->toDateString(),
                'registration_deadline' => $today->copy()->addDays(6)->toDateString(),
                'process_status' => 'waiting_registration',
                'is_match_generated' => false,
                'entry_fee' => 50,
                'currency' => 'EUR',
                'prize_pool' => 8500,
            ],
            [
                'key' => 'masters',
                'name' => 'Blue Table Masters',
                'description' => 'An invitational 8-ball event with a refined venue, strong field, and a full public schedule.',
                'country' => 'JP',
                'city' => 'Osaka',
                'discipline' => '8-Ball',
                'cover' => 'blue-table-masters.webp',
                'start_date' => $today->copy()->addDays(16)->toDateString(),
                'end_date' => $today->copy()->addDays(18)->toDateString(),
                'registration_start_date' => $today->copy()->subDays(5)->toDateString(),
                'registration_deadline' => $today->copy()->addDays(15)->toDateString(),
                'process_status' => 'waiting_registration',
                'is_match_generated' => false,
                'entry_fee' => 7500,
                'currency' => 'JPY',
                'prize_pool' => 1080000,
            ],
            [
                'key' => 'championship',
                'name' => 'CueBoard Championship Series',
                'description' => 'A flagship open championship built around high-level play and a welcoming player experience.',
                'country' => 'GB',
                'city' => 'Manchester',
                'discipline' => '9-Ball',
                'cover' => 'championship-feature.webp',
                'start_date' => $today->copy()->addDays(25)->toDateString(),
                'end_date' => $today->copy()->addDays(28)->toDateString(),
                'registration_start_date' => $today->copy()->subDays(3)->toDateString(),
                'registration_deadline' => $today->copy()->addDays(24)->toDateString(),
                'process_status' => 'waiting_registration',
                'is_match_generated' => false,
                'entry_fee' => 45,
                'currency' => 'GBP',
                'prize_pool' => 12000,
            ],
        ];
    }

    private function articleDefinitions($categories, array $competitions, array $players): array
    {
        $publishedAt = now();

        return [
            [
                'organizer_id' => $competitions['live']->organizer_id,
                'article_category_id' => $categories['tournament-news']->getKey(),
                'title' => 'The moments that define a championship run',
                'slug' => 'home-demo-championship-moments',
                'description' => '<p>From the opening break to the final pressure shot, the best tournaments are shaped by patience, preparation, and one decision at a time.</p>',
                'cover' => self::ASSET_PATH.'championship-feature.webp',
                'redirect_type' => 'tournament',
                'redirect_competition_id' => $competitions['live']->getKey(),
                'is_featured' => true,
                'status' => 'published',
                'published_at' => $publishedAt->copy()->subHours(3),
            ],
            [
                'organizer_id' => $competitions['live']->organizer_id,
                'article_category_id' => $categories['player-stories']->getKey(),
                'title' => 'Nico Vale on finding rhythm at the table',
                'slug' => 'home-demo-nico-vale-player-story',
                'description' => '<p>Ranked player Nico Vale shares the small routines that help him reset between racks and stay composed through a close match.</p>',
                'cover' => self::ASSET_PATH.'player-nico.webp',
                'redirect_type' => 'player',
                'redirect_player_id' => $players[0]->getKey(),
                'is_featured' => false,
                'status' => 'published',
                'published_at' => $publishedAt->copy()->subDay(),
            ],
            [
                'organizer_id' => $competitions['live']->organizer_id,
                'article_category_id' => $categories['community']->getKey(),
                'title' => 'A new season, shared across the cue-sports community',
                'slug' => 'home-demo-community-season',
                'description' => '<p>Players and organizers are preparing for a season of open competition, new rivalries, and more chances to meet at the table.</p>',
                'cover' => self::ASSET_PATH.'global-open.webp',
                'redirect_type' => 'tournament',
                'redirect_competition_id' => $competitions['international']->getKey(),
                'is_featured' => false,
                'status' => 'published',
                'published_at' => $publishedAt->copy()->subDays(2),
            ],
        ];
    }
}
