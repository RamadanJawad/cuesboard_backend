<?php

namespace Tests\Feature\Competition;

use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Regions\Country;
use App\Models\User;
use App\Models\Venue\Venue;
use App\Services\Matches\RoundRobinFixtureGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuickCreateLeagueDefaultsTest extends TestCase
{
    private User $owner;
    private Organizer $organizer;
    private Country $country;
    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');

        $this->country = Country::query()->create([
            'name' => 'Quick League Country '.uniqid(),
            'iso2' => strtoupper(fake()->unique()->lexify('??')),
            'iso3' => strtoupper(fake()->unique()->lexify('???')),
            'is_active' => true,
        ]);
        $this->owner = User::factory()->create(['is_organizer' => true]);
        $this->owner->forceFill(['timezone' => 'Asia/Muscat'])->save();
        $this->organizer = Organizer::query()->create([
            'user_id' => $this->owner->id,
            'country_id' => $this->country->id,
            'name' => 'Quick League Organizer',
            'email' => $this->owner->email,
            'phone' => '+10000000000',
            'logo' => 'organizers/quick-league-logo.png',
            'established_at' => 2020,
        ]);
        $this->venue = $this->organizer->venues()->create([
            'country_id' => $this->country->id,
            'name' => 'Quick League Venue '.uniqid(),
            'city' => 'Muscat',
            'address' => 'League Street 1',
            'table_count' => 4,
            'is_active' => true,
        ]);
    }

    public function test_minimal_quick_league_uses_profile_timezone_defaults_nullable_fields_and_existing_public_flows(): void
    {
        $this->actingAsApi($this->owner)
            ->putJson('/api/organizer-profile', ['timezone' => 'Asia/Muscat'])
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Muscat');

        $response = $this->postLeague(['status' => 'published'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'league')
            ->assertJsonPath('data.format', 'round_robin')
            ->assertJsonPath('data.visibility', 'public')
            ->assertJsonPath('data.registration_type', 'open')
            ->assertJsonPath('data.approval_required', true)
            ->assertJsonPath('data.timezone', 'Asia/Muscat')
            ->assertJsonPath('data.start_date', null)
            ->assertJsonPath('data.end_date', null)
            ->assertJsonPath('data.check_in_time', null)
            ->assertJsonPath('data.first_match_time', null)
            ->assertJsonPath('data.last_match_time', null)
            ->assertJsonPath('data.checkout_time', null)
            ->assertJsonPath('data.estimated_match_value', null)
            ->assertJsonPath('data.estimated_match_type', null)
            ->assertJsonPath('data.support_contact', null)
            ->assertJsonPath('data.contact_email', null)
            ->assertJsonPath('data.dress_type', null)
            ->assertJsonPath('data.refund_policy', null)
            ->assertJsonPath('data.stream_url', null)
            ->assertJsonPath('data.player_requirements', null)
            ->assertJsonCount(0, 'data.tags')
            ->assertJsonCount(0, 'data.documents');

        $competition = Competition::query()->findOrFail((int) $response->json('data.id'));
        $createdAt = CarbonImmutable::parse($competition->getRawOriginal('created_at'), 'UTC');
        $localDate = $createdAt->setTimezone('Asia/Muscat')->toDateString();
        $expectedDeadline = CarbonImmutable::parse($localDate, 'UTC')->addMonthNoOverflow()->toDateString();

        $this->assertSame($localDate, $competition->registration_start_date->toDateString());
        $this->assertSame($expectedDeadline, $competition->registration_deadline->toDateString());

        $this->getJson('/api/competitions?type=league')
            ->assertOk()
            ->assertJsonFragment(['id' => $competition->id]);
        $this->getJson('/api/competitions/'.$competition->id.'/standings')
            ->assertOk()
            ->assertJsonPath('data.standings.total', 0);

        $player = User::factory()->create();
        $player->player()->create(['full_name' => 'Quick League Player']);
        $this->actingAsApi($player)
            ->postJson('/api/competitions/'.$competition->id.'/registrations', [])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_league_rules_and_welcome_message_are_optional_and_nulls_serialize(): void
    {
        $payload = $this->leaguePayload(['name' => 'League without guidelines']);
        unset($payload['rules'], $payload['welcome_message']);

        $response = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
            ->assertCreated()
            ->assertJsonPath('data.rules', null)
            ->assertJsonPath('data.welcome_message', null);

        $competition = Competition::query()->findOrFail((int) $response->json('data.id'));
        $this->assertNull($competition->rules);
        $this->assertNull($competition->welcome_message);

        $this->postLeague([
            'name' => 'League with explicit null guidelines',
            'rules' => null,
            'welcome_message' => null,
        ])
            ->assertCreated()
            ->assertJsonPath('data.rules', null)
            ->assertJsonPath('data.welcome_message', null);
    }

    public function test_league_guidelines_accept_valid_values_and_reject_malformed_values(): void
    {
        $response = $this->postLeague([
            'name' => 'League with guidelines',
            'rules' => 'League rules apply.',
            'welcome_message' => 'Welcome to the league.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.rules', 'League rules apply.')
            ->assertJsonPath('data.welcome_message', 'Welcome to the league.');

        $competition = Competition::query()->findOrFail((int) $response->json('data.id'));
        $this->assertSame('League rules apply.', $competition->rules);
        $this->assertSame('Welcome to the league.', $competition->welcome_message);

        foreach ([
            ['rules' => str_repeat('r', 20001), 'welcome_message' => str_repeat('w', 10001)],
            ['rules' => ['not', 'a', 'string'], 'welcome_message' => ['not', 'a', 'string']],
        ] as $index => $invalidText) {
            $invalid = $this->postLeague([
                'name' => 'League with malformed guidelines '.$index,
                ...$invalidText,
            ])->assertUnprocessable();
            $this->assertValidationFields($invalid, ['rules', 'welcome_message']);
        }
    }

    public function test_league_edits_preserve_omitted_text_and_allow_explicit_nulls(): void
    {
        $created = $this->postLeague(['name' => 'Editable league'])
            ->assertCreated();
        $competitionId = (int) $created->json('data.id');

        $this->actingAsApi($this->owner)
            ->patchJson('/api/competitions/'.$competitionId, ['name' => 'Edited league name'])
            ->assertOk()
            ->assertJsonPath('data.rules', 'League rules apply.')
            ->assertJsonPath('data.welcome_message', 'Welcome to the league.');

        $this->actingAsApi($this->owner)
            ->patchJson('/api/competitions/'.$competitionId, [
                'rules' => null,
                'welcome_message' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.rules', null)
            ->assertJsonPath('data.welcome_message', null);
    }

    public function test_whatsapp_is_nullable_and_accepted_on_competition_create_and_edit(): void
    {
        $created = $this->postLeague([
            'name' => 'League with WhatsApp',
            'whatsapp' => '+20 100 123 4567',
        ])->assertCreated()
            ->assertJsonPath('data.whatsapp', '+20 100 123 4567');
        $competitionId = (int) $created->json('data.id');

        $this->assertDatabaseHas('competitions', [
            'id' => $competitionId,
            'whatsapp' => '+20 100 123 4567',
        ]);

        $this->actingAsApi($this->owner)
            ->patchJson('/api/competitions/'.$competitionId, ['whatsapp' => '+968 9000 0000'])
            ->assertOk()
            ->assertJsonPath('data.whatsapp', '+968 9000 0000');

        $this->actingAsApi($this->owner)
            ->patchJson('/api/competitions/'.$competitionId, ['whatsapp' => null])
            ->assertOk()
            ->assertJsonPath('data.whatsapp', null);

        $this->assertDatabaseHas('competitions', [
            'id' => $competitionId,
            'whatsapp' => null,
        ]);
    }

    public function test_explicit_values_override_defaults_and_explicit_null_schedule_values_remain_null(): void
    {
        $this->owner->forceFill(['timezone' => 'Asia/Muscat'])->save();

        $this->postLeague([
            'name' => 'Explicit League Values',
            'visibility' => 'unlisted',
            'registration_type' => 'invite_only',
            'approval_required' => false,
            'timezone' => 'Africa/Cairo',
            'registration_start_date' => '2027-01-31',
            'registration_deadline' => '2027-03-05',
            'break_weeks' => 0,
            'estimated_match_value' => null,
            'estimated_match_type' => null,
        ])
            ->assertCreated()
            ->assertJsonPath('data.visibility', 'unlisted')
            ->assertJsonPath('data.registration_type', 'invite_only')
            ->assertJsonPath('data.approval_required', false)
            ->assertJsonPath('data.timezone', 'Africa/Cairo')
            ->assertJsonPath('data.registration_start_date', '2027-01-31')
            ->assertJsonPath('data.registration_deadline', '2027-03-05')
            ->assertJsonPath('data.break_weeks', 0)
            ->assertJsonPath('data.estimated_match_value', null)
            ->assertJsonPath('data.estimated_match_type', null);

        $this->postLeague([
            'name' => 'Explicit Null League Dates',
            'timezone' => null,
            'registration_start_date' => null,
            'registration_deadline' => null,
            'start_date' => null,
            'end_date' => null,
            'check_in_time' => null,
            'first_match_time' => null,
            'last_match_time' => null,
            'checkout_time' => null,
        ])
            ->assertCreated()
            ->assertJsonPath('data.timezone', null)
            ->assertJsonPath('data.registration_start_date', null)
            ->assertJsonPath('data.registration_deadline', null)
            ->assertJsonPath('data.start_date', null)
            ->assertJsonPath('data.end_date', null)
            ->assertJsonPath('data.check_in_time', null)
            ->assertJsonPath('data.first_match_time', null)
            ->assertJsonPath('data.last_match_time', null)
            ->assertJsonPath('data.checkout_time', null);
    }

    public function test_registration_deadline_uses_safe_month_clamping_for_leap_and_non_leap_years(): void
    {
        $this->owner->forceFill(['timezone' => 'Asia/Muscat'])->save();

        foreach ([
            ['2027-01-31', '2027-02-28'],
            ['2028-01-31', '2028-02-29'],
        ] as [$start, $deadline]) {
            $this->postLeague([
                'name' => 'Month Clamp League '.$start,
                'registration_start_date' => $start,
            ])
                ->assertCreated()
                ->assertJsonPath('data.registration_start_date', $start)
                ->assertJsonPath('data.registration_deadline', $deadline);
        }
    }

    public function test_missing_or_invalid_profile_timezone_fails_with_timezone_validation_error(): void
    {
        foreach ([null, 'Mars/Olympus'] as $timezone) {
            $this->owner->forceFill(['timezone' => $timezone])->save();
            $response = $this->postLeague()->assertUnprocessable();
            $this->assertValidationFields($response, ['timezone']);
        }

        $this->assertDatabaseCount('competitions', 0);
    }

    public function test_invalid_supplied_optional_fields_and_partial_duration_pairs_are_rejected(): void
    {
        $response = $this->postLeague([
            'visibility' => 'hidden',
            'registration_type' => 'automatic',
            'registration_start_date' => 'not-a-date',
            'timezone' => 'Mars/Olympus',
            'first_match_time' => '25:30',
            'contact_email' => 'not-an-email',
        ])->assertUnprocessable();
        $this->assertValidationFields($response, [
            'visibility', 'registration_type', 'registration_start_date', 'timezone',
            'first_match_time', 'contact_email',
        ]);

        $response = $this->postLeague(['estimated_match_value' => 30])->assertUnprocessable();
        $this->assertValidationFields($response, ['estimated_match_type']);

        $response = $this->postLeague(['estimated_match_type' => 'minute'])->assertUnprocessable();
        $this->assertValidationFields($response, ['estimated_match_value']);
    }

    public function test_league_rounds_points_and_season_cadence_remain_required(): void
    {
        foreach (['rounds', 'points_system', 'season_name', 'match_days', 'match_frequency', 'break_weeks'] as $field) {
            $payload = $this->leaguePayload(['name' => 'Missing '.$field]);
            unset($payload[$field]);

            $response = $this->actingAsApi($this->owner)
                ->post('/api/competitions', $payload, $this->apiHeaders())
                ->assertUnprocessable();
            $this->assertValidationFields($response, [$field]);
        }
    }

    public function test_explicit_approval_false_keeps_the_existing_automatic_free_registration_behavior(): void
    {
        $competition = $this->postLeague([
            'name' => 'Automatic Approval League',
            'status' => 'published',
            'approval_required' => false,
        ])
            ->assertCreated()
            ->assertJsonPath('data.approval_required', false)
            ->json('data.id');

        $player = User::factory()->create();
        $player->player()->create(['full_name' => 'Automatically Approved Player']);

        $this->actingAsApi($player)
            ->postJson('/api/competitions/'.$competition.'/registrations', [])
            ->assertCreated()
            ->assertJsonPath('data.status', 'approved');
    }

    public function test_registration_opening_and_deadline_dates_are_enforced_for_quick_leagues(): void
    {
        $now = CarbonImmutable::now('Asia/Muscat');
        $tomorrow = $now->addDay()->toDateString();
        $futureDeadline = $now->addDays(7)->toDateString();
        $yesterday = $now->subDay()->toDateString();
        $pastOpen = $now->subDays(7)->toDateString();

        $notYetOpen = (int) $this->postLeague([
            'name' => 'Future Registration League',
            'status' => 'published',
            'timezone' => 'Asia/Muscat',
            'registration_start_date' => $tomorrow,
            'registration_deadline' => $futureDeadline,
        ])->assertCreated()->json('data.id');

        $closed = (int) $this->postLeague([
            'name' => 'Closed Registration League',
            'status' => 'published',
            'timezone' => 'Asia/Muscat',
            'registration_start_date' => $pastOpen,
            'registration_deadline' => $yesterday,
        ])->assertCreated()->json('data.id');

        $player = User::factory()->create();
        $player->player()->create(['full_name' => 'Registration Date Player']);

        $this->actingAsApi($player)
            ->postJson('/api/competitions/'.$notYetOpen.'/registrations', [])
            ->assertStatus(409);
        $this->actingAsApi($player)
            ->postJson('/api/competitions/'.$closed.'/registrations', [])
            ->assertStatus(409);
    }

    public function test_quick_league_without_schedule_generates_unscheduled_round_robin_fixtures(): void
    {
        $competitionId = (int) $this->postLeague([
            'name' => 'Unscheduled Quick League',
            'status' => 'published',
            'rounds' => 1,
        ])->assertCreated()->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);

        foreach (['Fixture Player One', 'Fixture Player Two'] as $name) {
            $playerUser = User::factory()->create();
            $playerUser->player()->create(['full_name' => $name]);
            $competition->registrations()->create([
                'user_id' => $playerUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
            ]);
        }

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'schedule_matches' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.schedule.generation_mode', 'round_robin')
            ->assertJsonPath('data.schedule.organizational_rounds', 1)
            ->assertJsonPath('data.schedule.total_match_count', 1)
            ->assertJsonPath('data.schedule.scheduled_match_count', 0)
            ->assertJsonPath('data.schedule.unscheduled_match_count', 1)
            ->assertJsonPath('data.schedule.estimated_match_duration_minutes', null)
            ->assertJsonPath('data.schedule.timestamps_are_planned', false)
            ->assertJsonPath('data.matches.0.status', 'ready')
            ->assertJsonPath('data.matches.0.scheduled_at', null)
            ->assertJsonPath('data.matches.0.venue_id', null)
            ->assertJsonPath('data.matches.0.table_number', null)
            ->assertJsonPath('data.matches.0.started_at', null)
            ->assertJsonPath('data.matches.0.finished_at', null)
            ->assertJsonPath('data.matches.0.winner_id', null)
            ->assertJsonPath('data.matches.0.loser_id', null);

        $this->assertSame(1, $competition->matches()->count());
        $match = $competition->matches()->firstOrFail();
        $this->assertSame('in_progress', $competition->fresh()->process_status);
        $this->assertTrue((bool) $competition->fresh()->is_match_generated);
        $this->assertSame('regular_round', $match->round_type);
        $this->assertSame(1, (int) $match->round_number);
        $this->assertSame(0, (int) $match->player_1_score);
        $this->assertSame(0, (int) $match->player_2_score);
        $this->assertNull($match->scheduled_at);
        $this->assertNull($match->venue_id);
        $this->assertNull($match->table_number);

        $this->actingAsApi($this->owner)
            ->getJson('/api/organizer/matches?competition_id='.$competitionId.'&schedule_state=unscheduled')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.status', 'ready')
            ->assertJsonPath('data.data.0.scheduled_at', null)
            ->assertJsonPath('data.data.0.venue_id', null)
            ->assertJsonPath('data.data.0.table_number', null)
            ->assertJsonPath('data.data.0.round_number', 1);

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'schedule_matches' => false,
            ])
            ->assertUnprocessable();
        $this->assertSame(1, $competition->matches()->count());
    }

    public function test_scheduled_quick_league_fills_missing_schedule_values_from_organizer_timezone(): void
    {
        $competitionId = (int) $this->postLeague([
            'name' => 'Quick League With Scheduling Defaults',
            'status' => 'published',
            'rounds' => 1,
            'timezone' => null,
        ])->assertCreated()->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);

        foreach (['Default Schedule Player One', 'Default Schedule Player Two'] as $name) {
            $playerUser = User::factory()->create();
            $playerUser->player()->create(['full_name' => $name]);
            $competition->registrations()->create([
                'user_id' => $playerUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
            ]);
        }

        $localBefore = CarbonImmutable::now('Asia/Muscat');
        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', ['competition_id' => $competitionId])
            ->assertCreated()
            ->assertJsonPath('data.schedule.timezone', 'Asia/Muscat')
            ->assertJsonPath('data.schedule.estimated_match_duration_minutes', 60)
            ->assertJsonPath('data.schedule.scheduled_match_count', 1)
            ->assertJsonPath('data.schedule.timestamps_are_planned', true);

        $competition->refresh();
        $this->assertSame('Asia/Muscat', $competition->timezone);
        $this->assertSame($localBefore->toDateString(), $competition->start_date->toDateString());
        $this->assertSame(60, (int) $competition->estimated_match_value);
        $this->assertSame('minute', $competition->estimated_match_type);

        $firstMatch = CarbonImmutable::createFromFormat(
            '!Y-m-d H:i',
            $competition->start_date->toDateString().' '.substr((string) $competition->first_match_time, 0, 5),
            $competition->timezone,
        );
        $this->assertTrue($firstMatch->gte($localBefore->startOfMinute()));
        $this->assertTrue($firstMatch->lte(CarbonImmutable::now('Asia/Muscat')->addMinutes(2)));
        $this->assertSame($firstMatch->addHour()->format('H:i'), substr((string) $competition->checkout_time, 0, 5));

        $match = $competition->matches()->firstOrFail();
        $this->assertSame(
            $firstMatch->utc()->format('Y-m-d H:i:s'),
            $match->scheduled_at->copy()->utc()->format('Y-m-d H:i:s'),
        );
    }

    public function test_fixture_generation_waits_until_at_least_two_players_are_approved(): void
    {
        $competitionId = (int) $this->postLeague([
            'name' => 'League With Pending Roster',
            'status' => 'published',
            'rounds' => 1,
        ])->assertCreated()->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);

        $approvedUser = User::factory()->create();
        $approvedUser->player()->create(['full_name' => 'Approved Player']);
        $competition->registrations()->create([
            'user_id' => $approvedUser->id,
            'status' => 'approved',
            'entry_fee_amount' => '0.00',
            'currency' => null,
        ]);

        $pendingUser = User::factory()->create();
        $pendingUser->player()->create(['full_name' => 'Pending Player']);
        $pendingRegistration = $competition->registrations()->create([
            'user_id' => $pendingUser->id,
            'status' => 'pending',
            'entry_fee_amount' => '0.00',
            'currency' => null,
        ]);

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'schedule_matches' => false,
            ])
            ->assertUnprocessable();
        $this->assertSame(0, $competition->matches()->count());
        $this->assertSame('waiting_registration', $competition->fresh()->process_status);

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/registrations/'.$pendingRegistration->id.'/approve')
            ->assertOk();

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'schedule_matches' => false,
            ])
            ->assertCreated()
            ->assertJsonCount(1, 'data.matches');
        $this->assertSame(1, $competition->matches()->count());
    }

    public function test_unscheduled_quick_league_fixtures_keep_round_robin_pairings_and_do_not_count_in_standings(): void
    {
        $competitionId = (int) $this->postLeague([
            'name' => 'Unscheduled Five Player League',
            'status' => 'published',
            'rounds' => 5,
        ])->assertCreated()->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);
        $competition->venues()->detach();
        $players = [];

        for ($index = 1; $index <= 5; $index++) {
            $playerUser = User::factory()->create();
            $players[] = $playerUser->player()->create(['full_name' => "Round Robin Player {$index}"]);
            $competition->registrations()->create([
                'user_id' => $playerUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
                'approved_at' => now()->addSeconds($index),
            ]);
        }

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'schedule_matches' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.schedule.organizational_rounds', 5)
            ->assertJsonPath('data.schedule.total_match_count', 10)
            ->assertJsonPath('data.schedule.scheduled_match_count', 0)
            ->assertJsonPath('data.schedule.unscheduled_match_count', 10)
            ->assertJsonPath('data.schedule.available_slot_count', 0)
            ->assertJsonPath('data.schedule.timestamps_are_planned', false);

        $matches = $competition->matches()->orderBy('match_number')->get();
        $expectedRounds = app(RoundRobinFixtureGenerator::class)->generate(
            array_map(fn ($player) => (int) $player->getKey(), $players),
            5,
        );
        $pairKeys = [];
        $opponentCounts = array_fill_keys(array_map(fn ($player) => (int) $player->getKey(), $players), 0);

        $this->assertCount(10, $matches);
        foreach ($expectedRounds as $roundIndex => $fixtures) {
            $actualRound = $matches->where('round_number', $roundIndex + 1)->values();
            $this->assertCount(count($fixtures), $actualRound);
            $roundPlayers = [];

            foreach ($fixtures as $fixtureIndex => $fixture) {
                $match = $actualRound[$fixtureIndex];
                $this->assertSame('ready', $match->status);
                $this->assertSame('regular_round', $match->round_type);
                $this->assertSame((int) $fixture['player_1_id'], (int) $match->player_1_id);
                $this->assertSame((int) $fixture['player_2_id'], (int) $match->player_2_id);
                $this->assertNull($match->venue_id);
                $this->assertNull($match->table_number);
                $this->assertNull($match->scheduled_at);
                $this->assertNull($match->started_at);
                $this->assertNull($match->finished_at);
                $this->assertNull($match->winner_id);
                $this->assertNull($match->loser_id);
                $this->assertSame(0, (int) $match->player_1_score);
                $this->assertSame(0, (int) $match->player_2_score);

                $pair = [(int) $match->player_1_id, (int) $match->player_2_id];
                sort($pair);
                $pairKeys[] = implode(':', $pair);
                $opponentCounts[$pair[0]]++;
                $opponentCounts[$pair[1]]++;
                $roundPlayers[] = $pair[0];
                $roundPlayers[] = $pair[1];
            }

            $this->assertCount(count($roundPlayers), array_unique($roundPlayers));
        }

        $this->assertCount(10, array_unique($pairKeys));
        $this->assertSame([4, 4, 4, 4, 4], array_values($opponentCounts));
        $this->getJson('/api/competitions/'.$competitionId.'/standings?per_page=50')
            ->assertOk()
            ->assertJsonPath('data.standings.data.0.played', 0)
            ->assertJsonPath('data.standings.data.0.points', 0);

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'schedule_matches' => false,
            ])
            ->assertUnprocessable();
        $this->assertSame(10, $competition->matches()->count());
    }

    public function test_normal_league_generation_still_schedules_by_default_when_the_option_is_omitted(): void
    {
        $competitionId = (int) $this->postLeague([
            'name' => 'Normal Scheduled League',
            'status' => 'published',
            'rounds' => 1,
            'start_date' => '2026-11-02',
            'end_date' => '2026-11-02',
            'timezone' => 'Asia/Muscat',
            'registration_start_date' => '2026-10-31',
            'registration_deadline' => '2026-11-01',
            'first_match_time' => '13:00',
            'checkout_time' => '21:00',
            'estimated_match_value' => 60,
            'estimated_match_type' => 'minute',
        ])->assertCreated()->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);

        foreach (['Normal Player One', 'Normal Player Two'] as $index => $name) {
            $playerUser = User::factory()->create();
            $playerUser->player()->create(['full_name' => $name]);
            $competition->registrations()->create([
                'user_id' => $playerUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
                'approved_at' => now()->addSeconds($index + 1),
            ]);
        }

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', ['competition_id' => $competitionId])
            ->assertCreated()
            ->assertJsonPath('data.schedule.scheduled_match_count', 1)
            ->assertJsonPath('data.schedule.unscheduled_match_count', 0)
            ->assertJsonPath('data.schedule.timestamps_are_planned', true);

        $match = $competition->matches()->firstOrFail();
        $this->assertNotNull($match->scheduled_at);
        $this->assertSame($this->venue->id, (int) $match->venue_id);
        $this->assertNotNull($match->table_number);
        $competition->refresh();
        $this->assertSame('2026-11-02', $competition->start_date->toDateString());
        $this->assertSame('Asia/Muscat', $competition->timezone);
        $this->assertSame('13:00', substr((string) $competition->first_match_time, 0, 5));
        $this->assertSame('21:00', substr((string) $competition->checkout_time, 0, 5));
        $this->assertSame(60, (int) $competition->estimated_match_value);
        $this->assertSame('minute', $competition->estimated_match_type);
    }

    public function test_quick_league_matches_can_be_scheduled_individually_with_duration_and_conflicts_checked(): void
    {
        $competitionId = (int) $this->postLeague([
            'name' => 'Quick League To Schedule Later',
            'status' => 'published',
            'rounds' => 3,
            'timezone' => 'Asia/Muscat',
            'first_match_time' => '13:00',
            'checkout_time' => '21:00',
        ])->assertCreated()->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);

        for ($index = 1; $index <= 3; $index++) {
            $playerUser = User::factory()->create();
            $playerUser->player()->create(['full_name' => "Schedule Player {$index}"]);
            $competition->registrations()->create([
                'user_id' => $playerUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
                'approved_at' => now()->addSeconds($index),
            ]);
        }

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'schedule_matches' => false,
            ])
            ->assertCreated();

        $matches = $competition->matches()->orderBy('match_number')->get();
        $first = $matches[0];
        $second = $matches[1];
        $initialParticipants = [(int) $first->player_1_id, (int) $first->player_2_id];
        $initialRound = (int) $first->round_number;
        $scheduledDate = CarbonImmutable::now('Asia/Muscat')->addDay()->toDateString();
        $schedule = [
            'venue_id' => $this->venue->id,
            'table_number' => 1,
            'scheduled_at' => $scheduledDate.' 22:00:00',
            'duration_minutes' => 60,
        ];

        $otherOrganizerUser = User::factory()->create(['is_organizer' => true]);
        $otherOrganizer = Organizer::query()->create([
            'user_id' => $otherOrganizerUser->id,
            'country_id' => $this->country->id,
            'name' => 'Other Quick League Organizer',
            'email' => $otherOrganizerUser->email,
            'phone' => '+10000000001',
            'logo' => 'organizers/other-quick-league-logo.png',
            'established_at' => 2020,
        ]);
        $foreignVenue = $otherOrganizer->venues()->create([
            'country_id' => $this->country->id,
            'name' => 'Foreign Quick League Venue',
            'city' => 'Muscat',
            'address' => 'Other League Street',
            'table_count' => 2,
            'is_active' => true,
        ]);
        $this->actingAsApi($otherOrganizerUser)
            ->putJson('/api/organizer/matches/'.$first->id.'/schedule', $schedule)
            ->assertForbidden();
        $this->assertNull($first->fresh()->scheduled_at);

        $this->actingAsApi($this->owner)
            ->putJson('/api/organizer/matches/'.$first->id.'/schedule', [
                ...$schedule,
                'venue_id' => $foreignVenue->id,
            ])
            ->assertUnprocessable()
            ->assertJsonFragment(['field' => 'venue_id']);
        $this->actingAsApi($this->owner)
            ->putJson('/api/organizer/matches/'.$first->id.'/schedule', [
                ...$schedule,
                'table_number' => 99,
            ])
            ->assertUnprocessable()
            ->assertJsonFragment(['field' => 'table_number']);

        $this->actingAsApi($this->owner)
            ->putJson('/api/organizer/matches/'.$first->id.'/schedule', [
                'venue_id' => $this->venue->id,
                'table_number' => 1,
                'scheduled_at' => $scheduledDate.' 22:00:00',
            ])
            ->assertUnprocessable()
            ->assertJsonFragment(['field' => 'duration_minutes']);

        $this->actingAsApi($this->owner)
            ->putJson('/api/organizer/matches/'.$first->id.'/schedule', $schedule)
            ->assertOk()
            ->assertJsonPath('data.venue_id', $this->venue->id)
            ->assertJsonPath('data.table_number', '1');

        $this->assertNotNull($first->fresh()->scheduled_at);
        $this->assertSame('22:00', $first->fresh()->scheduled_at->setTimezone('Asia/Muscat')->format('H:i'));
        $this->assertSame('1', $first->fresh()->table_number);
        $this->assertSame($initialParticipants, [(int) $first->fresh()->player_1_id, (int) $first->fresh()->player_2_id]);
        $this->assertSame($initialRound, (int) $first->fresh()->round_number);
        $this->assertSame(0, (int) $first->fresh()->player_1_score);
        $this->assertSame(0, (int) $first->fresh()->player_2_score);

        $this->actingAsApi($this->owner)
            ->putJson('/api/organizer/matches/'.$first->id.'/schedule', [
                ...$schedule,
                'scheduled_at' => $scheduledDate.' 23:00:00',
            ])
            ->assertOk();

        $this->actingAsApi($this->owner)
            ->putJson('/api/organizer/matches/'.$second->id.'/schedule', [
                ...$schedule,
                'scheduled_at' => $scheduledDate.' 23:30:00',
            ])
            ->assertUnprocessable()
            ->assertJsonFragment(['field' => 'scheduled_at']);

        $this->assertNull($second->fresh()->scheduled_at);
        $this->assertNull($second->fresh()->venue_id);
        $this->assertNull($second->fresh()->table_number);
    }

    public function test_league_generation_starts_the_league_from_the_actual_eligible_roster(): void
    {
        $scenarios = [
            ['players' => 10, 'max_players' => 16, 'configured_rounds' => 15, 'fixture_rounds' => 9, 'matches' => 45],
            ['players' => 8, 'max_players' => 16, 'configured_rounds' => 15, 'fixture_rounds' => 7, 'matches' => 28],
            ['players' => 7, 'max_players' => 7, 'configured_rounds' => 6, 'fixture_rounds' => 7, 'matches' => 21],
        ];

        foreach ($scenarios as $scenario) {
            $competitionId = (int) $this->postLeague([
                'name' => 'Actual Roster League '.$scenario['players'],
                'status' => 'published',
                'max_players' => $scenario['max_players'],
                'rounds' => $scenario['configured_rounds'],
            ])->assertCreated()->json('data.id');
            $competition = Competition::query()->findOrFail($competitionId);
            $this->assertSame(0, $competition->matches()->count(), 'Creating a League must not start it or create fixtures.');
            $this->assertSame('waiting_registration', $competition->process_status);
            $this->assertFalse((bool) $competition->is_match_generated);

            $eligiblePlayerIds = [];
            for ($index = 1; $index <= $scenario['players']; $index++) {
                $playerUser = User::factory()->create();
                $player = $playerUser->player()->create(['full_name' => "Eligible {$scenario['players']} Player {$index}"]);
                $eligiblePlayerIds[] = (int) $player->id;
                $competition->registrations()->create([
                    'user_id' => $playerUser->id,
                    'status' => 'approved',
                    'entry_fee_amount' => '0.00',
                    'currency' => null,
                    'approved_at' => now()->addSeconds($index),
                ]);
            }

            $playerBlockedUser = User::factory()->create();
            $playerBlockedUser->player()->create([
                'full_name' => 'Admin Blocked Player',
                'admin_blocked' => true,
            ]);
            $competition->registrations()->create([
                'user_id' => $playerBlockedUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
            ]);

            $blockedUser = User::factory()->create(['status' => 'BLOCKED']);
            $blockedUser->player()->create(['full_name' => 'Blocked Player']);
            $competition->registrations()->create([
                'user_id' => $blockedUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
            ]);

            $deletedUser = User::factory()->create();
            $deletedPlayer = $deletedUser->player()->create(['full_name' => 'Deleted Player']);
            $deletedPlayer->delete();
            $competition->registrations()->create([
                'user_id' => $deletedUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
            ]);

            $this->actingAsApi($this->owner)
                ->getJson('/api/organizer/competitions/'.$competitionId)
                ->assertOk()
                ->assertJsonPath('data.registration_open', true)
                ->assertJsonPath('data.has_started', false)
                ->assertJsonPath('data.is_match_generated', false)
                ->assertJsonPath('data.can_generate_fixtures', true)
                ->assertJsonPath('data.eligible_approved_players_count', $scenario['players'])
                ->assertJsonPath('data.expected_fixture_round_count', $scenario['fixture_rounds'])
                ->assertJsonPath('data.expected_fixture_match_count', $scenario['matches'])
                ->assertJsonPath('data.generated_round_count', 0)
                ->assertJsonPath('data.generated_match_count', 0)
                ->assertJsonPath('data.registration_status_counts.approved', $scenario['players'] + 3);

            $this->actingAsApi($this->owner)
                ->postJson('/api/organizer/matches/generate', [
                    'competition_id' => $competitionId,
                    'schedule_matches' => false,
                ])
                ->assertCreated()
                ->assertJsonPath('data.schedule.participant_count', $scenario['players'])
                ->assertJsonPath('data.schedule.organizational_rounds', $scenario['fixture_rounds'])
                ->assertJsonPath('data.schedule.total_match_count', $scenario['matches'])
                ->assertJsonPath('data.schedule.scheduled_match_count', 0)
                ->assertJsonPath('data.schedule.unscheduled_match_count', $scenario['matches']);

            $matches = $competition->matches()->orderBy('match_number')->get();
            $this->assertCount($scenario['matches'], $matches);
            $this->assertSame($scenario['configured_rounds'], $competition->fresh()->rounds);
            $this->assertSame($scenario['max_players'], $competition->fresh()->max_players);
            $this->assertSame('in_progress', $competition->fresh()->process_status);
            $this->assertTrue((bool) $competition->fresh()->is_match_generated);
            $this->assertSame($scenario['fixture_rounds'], $matches->pluck('round_number')->unique()->count());
            $this->assertSame(
                $eligiblePlayerIds,
                $matches->flatMap(fn ($match) => [(int) $match->player_1_id, (int) $match->player_2_id])
                    ->unique()->sort()->values()->all(),
            );

            $pairs = [];
            foreach ($matches as $match) {
                $this->assertSame('ready', $match->status);
                $this->assertSame('regular_round', $match->round_type);
                $this->assertNull($match->scheduled_at);
                $this->assertNull($match->venue_id);
                $this->assertNull($match->table_number);
                $this->assertNull($match->started_at);
                $this->assertNull($match->finished_at);
                $this->assertNull($match->winner_id);
                $this->assertNull($match->loser_id);
                $this->assertSame(0, (int) $match->player_1_score);
                $this->assertSame(0, (int) $match->player_2_score);

                $pair = [(int) $match->player_1_id, (int) $match->player_2_id];
                sort($pair);
                $pairs[] = implode(':', $pair);
            }
            $this->assertCount($scenario['matches'], array_unique($pairs));

            $this->actingAsApi($this->owner)
                ->getJson('/api/organizer/competitions/'.$competitionId)
                ->assertOk()
                ->assertJsonPath('data.registration_open', false)
                ->assertJsonPath('data.has_started', true)
                ->assertJsonPath('data.is_match_generated', true)
                ->assertJsonPath('data.can_generate_fixtures', false)
                ->assertJsonPath('data.eligible_approved_players_count', $scenario['players'])
                ->assertJsonPath('data.expected_fixture_round_count', null)
                ->assertJsonPath('data.expected_fixture_match_count', null)
                ->assertJsonPath('data.generated_round_count', $scenario['fixture_rounds'])
                ->assertJsonPath('data.generated_match_count', $scenario['matches']);
        }
    }

    public function test_generation_closes_league_registration_and_prevents_late_roster_changes(): void
    {
        $competitionId = (int) $this->postLeague([
            'name' => 'Roster Lock League',
            'status' => 'published',
            'approval_required' => true,
            'max_players' => 16,
            'rounds' => 15,
        ])->assertCreated()->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);

        $approvedRegistration = null;
        for ($index = 1; $index <= 2; $index++) {
            $playerUser = User::factory()->create();
            $playerUser->player()->create(['full_name' => "Locked Roster Player {$index}"]);
            $approvedRegistration = $competition->registrations()->create([
                'user_id' => $playerUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
            ]);
        }

        $pendingUser = User::factory()->create();
        $pendingUser->player()->create(['full_name' => 'Late Approval Player']);
        $pending = $competition->registrations()->create([
            'user_id' => $pendingUser->id,
            'status' => 'pending',
            'entry_fee_amount' => '0.00',
            'currency' => null,
        ]);

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'schedule_matches' => false,
            ])
            ->assertCreated();

        $newUser = User::factory()->create();
        $newUser->player()->create(['full_name' => 'New League Player']);
        $this->actingAsApi($newUser)
            ->postJson('/api/competitions/'.$competitionId.'/registrations', [])
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'League registration and approval are closed because the round-robin fixtures have been generated.']);

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/registrations/'.$pending->id.'/approve')
            ->assertStatus(409);
        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/registrations/'.$approvedRegistration->id.'/reject', ['reason' => 'Late roster edit'])
            ->assertStatus(409);

        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertSame('approved', $approvedRegistration->fresh()->status);
        $this->assertSame(1, $competition->matches()->count());
        $this->assertSame(3, $competition->registrations()->count());
    }

    public function test_generation_is_authorized_and_schedule_failure_rolls_back_the_league_start(): void
    {
        $competitionId = (int) $this->postLeague([
            'name' => 'Atomic League Start',
            'status' => 'published',
            'rounds' => 1,
        ])->assertCreated()->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);
        foreach (['Atomic Player One', 'Atomic Player Two'] as $name) {
            $playerUser = User::factory()->create();
            $playerUser->player()->create(['full_name' => $name]);
            $competition->registrations()->create([
                'user_id' => $playerUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
            ]);
        }

        $otherUser = User::factory()->create(['is_organizer' => true]);
        Organizer::query()->create([
            'user_id' => $otherUser->id,
            'country_id' => $this->country->id,
            'name' => 'Unrelated Organizer',
            'email' => $otherUser->email,
            'phone' => '+10000000002',
            'logo' => 'organizers/unrelated.png',
            'established_at' => 2020,
        ]);
        $this->actingAsApi($otherUser)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'schedule_matches' => false,
            ])
            ->assertNotFound();

        $competition->venues()->detach();
        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', ['competition_id' => $competitionId])
            ->assertUnprocessable()
            ->assertJsonFragment(['field' => 'competition_id']);

        $this->assertSame(0, $competition->matches()->count());
        $this->assertFalse((bool) $competition->fresh()->is_match_generated);
        $this->assertSame('waiting_registration', $competition->fresh()->process_status);
    }

    public function test_league_invitation_mutations_are_closed_after_start(): void
    {
        $competitionId = (int) $this->postLeague([
            'name' => 'Invite Only Started League',
            'status' => 'published',
            'registration_type' => 'invite_only',
            'rounds' => 1,
        ])->assertCreated()->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);
        foreach (['Invite League Player One', 'Invite League Player Two'] as $name) {
            $playerUser = User::factory()->create();
            $playerUser->player()->create(['full_name' => $name]);
            $competition->registrations()->create([
                'user_id' => $playerUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
            ]);
        }
        $invitedUser = User::factory()->create();
        $invitedUser->player()->create(['full_name' => 'Invited After Start']);
        $invitation = $competition->invitations()->create(['user_id' => $invitedUser->id]);

        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'schedule_matches' => false,
            ])
            ->assertCreated();

        $anotherUser = User::factory()->create();
        $anotherUser->player()->create(['full_name' => 'Another Invitee']);
        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/competitions/'.$competitionId.'/invitations', ['user_id' => $anotherUser->id])
            ->assertStatus(409);
        $this->actingAsApi($this->owner)
            ->deleteJson('/api/organizer/competitions/'.$competitionId.'/invitations/'.$invitation->id)
            ->assertStatus(409);
    }

    private function postLeague(array $overrides = [])
    {
        return $this->actingAsApi($this->owner)
            ->post('/api/competitions', $this->leaguePayload($overrides), $this->apiHeaders());
    }

    private function leaguePayload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'league',
            'status' => 'draft',
            'name' => 'Quick Create League',
            'description' => 'A league created with approved omission defaults.',
            'country_id' => $this->country->id,
            'city' => 'Muscat',
            'game_type' => 'Pool',
            'discipline' => '9-Ball',
            'ruleset' => 'World Pool Rules',
            'win_condition_type' => 'race_to',
            'race_to' => 5,
            'rounds' => 4,
            'points_system' => ['win' => 3, 'draw' => 1, 'loss' => 0],
            'handicap' => false,
            'division' => 'Open',
            'break_format' => 'Alternate Break',
            'max_players' => 16,
            'entry_fee' => '0.00',
            'prize_pool' => '0.00',
            'currency' => 'GBP',
            'prize_notes' => 'No cash prizes.',
            'season_name' => 'Quick League Season',
            'match_days' => ['Tue', 'Thu'],
            'match_frequency' => 'Weekly',
            'break_weeks' => 0,
            'rules' => 'League rules apply.',
            'welcome_message' => 'Welcome to the league.',
            'primary_venue_id' => $this->venue->id,
            'venues' => [$this->venue->id],
            'cover' => UploadedFile::fake()->image('quick-league-cover.png'),
        ], $overrides);
    }

    /** @param list<string> $fields */
    private function assertValidationFields($response, array $fields): void
    {
        foreach ($fields as $field) {
            $response->assertJsonFragment(['field' => $field]);
        }
    }
}
