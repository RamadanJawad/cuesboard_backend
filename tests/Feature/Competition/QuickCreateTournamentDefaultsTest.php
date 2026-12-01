<?php

namespace Tests\Feature\Competition;

use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Regions\Country;
use App\Models\User;
use App\Models\Venue\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuickCreateTournamentDefaultsTest extends TestCase
{
    private User $owner;
    private Organizer $organizer;
    private Country $country;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');

        $this->country = Country::query()->create([
            'name' => 'Quick Create Country '.uniqid(),
            'iso2' => strtoupper(fake()->unique()->lexify('??')),
            'iso3' => strtoupper(fake()->unique()->lexify('???')),
            'is_active' => true,
        ]);
        $this->owner = User::factory()->create(['is_organizer' => true]);
        $this->organizer = Organizer::query()->create([
            'user_id' => $this->owner->id,
            'country_id' => $this->country->id,
            'name' => 'Quick Create Organizer',
            'email' => $this->owner->email,
            'phone' => '+10000000000',
            'logo' => 'organizers/logo.png',
            'established_at' => 2020,
        ]);
    }

    public function test_minimal_tournament_creation_defaults_fields_and_supports_public_registration(): void
    {
        $this->owner->forceFill(['timezone' => 'Pacific/Kiritimati'])->save();
        $venue = $this->createVenue();
        $payload = $this->tournamentPayload($venue, ['status' => 'published']);
        $this->omitQuickCreateFields($payload);

        $response = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
            ->assertCreated()
            ->assertJsonPath('data.visibility', 'public')
            ->assertJsonPath('data.registration_type', 'open')
            ->assertJsonPath('data.approval_required', true)
            ->assertJsonPath('data.timezone', 'Pacific/Kiritimati')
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

        $competitionId = (int) $response->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);
        $createdAt = CarbonImmutable::parse($competition->getRawOriginal('created_at'), 'UTC');
        $localDate = $createdAt->setTimezone('Pacific/Kiritimati')->toDateString();
        $deadline = CarbonImmutable::parse($localDate, 'UTC')->addMonthNoOverflow()->toDateString();

        $this->assertSame($localDate, $competition->registration_start_date->toDateString());
        $this->assertSame($deadline, $competition->registration_deadline->toDateString());

        $this->getJson('/api/competitions?type=tournament')
            ->assertOk()
            ->assertJsonFragment(['id' => $competitionId]);
        $this->getJson('/api/competitions?type=tournament&timeframe=upcoming')
            ->assertOk()
            ->assertJsonPath('data.total', 0);
        $this->actingAsApi($this->owner)
            ->getJson('/api/competitions/'.$competitionId)
            ->assertOk()
            ->assertJsonPath('data.start_date', null)
            ->assertJsonPath('data.end_date', null)
            ->assertJsonPath('data.registration_type', 'open')
            ->assertJsonPath('data.approval_required', true);

        $playerUser = User::factory()->create();
        $playerUser->player()->create(['full_name' => 'Quick Create Player']);
        $this->actingAsApi($playerUser)
            ->postJson('/api/competitions/'.$competitionId.'/registrations', [])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_tournament_rules_and_welcome_message_are_optional_and_nulls_serialize(): void
    {
        foreach ([['rules'], ['welcome_message'], ['rules', 'welcome_message'], []] as $index => $omittedFields) {
            $payload = $this->tournamentPayload($this->createVenue(), [
                'name' => 'Optional Tournament Text '.$index,
            ]);
            foreach ($omittedFields as $field) {
                unset($payload[$field]);
            }
            if ($index === 3) {
                $payload['rules'] = null;
                $payload['welcome_message'] = null;
            }
            $expectedRules = in_array('rules', $omittedFields, true) || $index === 3
                ? null
                : 'Standard 9-Ball rules apply.';
            $expectedWelcomeMessage = in_array('welcome_message', $omittedFields, true) || $index === 3
                ? null
                : 'Welcome to the tournament.';

            $response = $this->actingAsApi($this->owner)
                ->postJson('/api/competitions', $payload)
                ->assertCreated()
                ->assertJsonPath('data.rules', $expectedRules)
                ->assertJsonPath('data.welcome_message', $expectedWelcomeMessage);

            $competition = Competition::query()->findOrFail((int) $response->json('data.id'));
            $this->assertSame($expectedRules, $competition->rules);
            $this->assertSame($expectedWelcomeMessage, $competition->welcome_message);
        }
    }

    public function test_tournament_rules_and_welcome_message_keep_validation_and_full_create_support(): void
    {
        $response = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $this->tournamentPayload($this->createVenue()))
            ->assertCreated()
            ->assertJsonPath('data.rules', 'Standard 9-Ball rules apply.')
            ->assertJsonPath('data.welcome_message', 'Welcome to the tournament.');

        $competition = Competition::query()->findOrFail((int) $response->json('data.id'));
        $this->assertSame('Standard 9-Ball rules apply.', $competition->rules);
        $this->assertSame('Welcome to the tournament.', $competition->welcome_message);

        foreach ([
            ['rules' => str_repeat('r', 20001), 'welcome_message' => str_repeat('w', 10001)],
            ['rules' => ['not', 'a', 'string'], 'welcome_message' => ['not', 'a', 'string']],
        ] as $index => $invalidText) {
            $payload = $this->tournamentPayload($this->createVenue(), [
                'name' => 'Invalid Tournament Text '.$index,
                ...$invalidText,
            ]);
            $invalid = $this->actingAsApi($this->owner)
                ->postJson('/api/competitions', $payload)
                ->assertUnprocessable();
            $this->assertValidationFields($invalid, ['rules', 'welcome_message']);
        }
    }

    public function test_tournament_edits_preserve_omitted_text_and_allow_explicit_nulls(): void
    {
        $created = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $this->tournamentPayload($this->createVenue()))
            ->assertCreated();
        $competitionId = (int) $created->json('data.id');

        $this->actingAsApi($this->owner)
            ->patchJson('/api/competitions/'.$competitionId, ['name' => 'Edited tournament name'])
            ->assertOk()
            ->assertJsonPath('data.rules', 'Standard 9-Ball rules apply.')
            ->assertJsonPath('data.welcome_message', 'Welcome to the tournament.');

        $this->actingAsApi($this->owner)
            ->patchJson('/api/competitions/'.$competitionId, [
                'rules' => null,
                'welcome_message' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.rules', null)
            ->assertJsonPath('data.welcome_message', null);
    }

    public function test_tournament_create_keeps_other_required_fields_required(): void
    {
        foreach (['name', 'description', 'format', 'venues'] as $field) {
            $payload = $this->tournamentPayload($this->createVenue(), ['name' => 'Missing '.$field]);
            unset($payload[$field]);

            $response = $this->actingAsApi($this->owner)
                ->postJson('/api/competitions', $payload)
                ->assertUnprocessable();
            $this->assertValidationFields($response, [$field]);
        }
    }

    public function test_timezone_saved_through_organizer_profile_drives_quick_create_defaults(): void
    {
        $this->actingAsApi($this->owner)
            ->putJson('/api/organizer-profile', ['timezone' => 'Asia/Muscat'])
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Muscat');

        $payload = $this->tournamentPayload($this->createVenue());
        $this->omitQuickCreateFields($payload);

        $response = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
            ->assertCreated()
            ->assertJsonPath('data.timezone', 'Asia/Muscat');

        $competition = Competition::query()->findOrFail((int) $response->json('data.id'));
        $createdAt = CarbonImmutable::parse($competition->getRawOriginal('created_at'), 'UTC');
        $localDate = $createdAt->setTimezone('Asia/Muscat')->toDateString();
        $deadline = CarbonImmutable::parse($localDate, 'UTC')->addMonthNoOverflow()->toDateString();

        $this->assertSame($localDate, $competition->registration_start_date->toDateString());
        $this->assertSame($deadline, $competition->registration_deadline->toDateString());
    }

    public function test_explicit_registration_start_uses_calendar_month_deadline_and_explicit_values_win(): void
    {
        $venue = $this->createVenue();
        $payload = $this->tournamentPayload($venue, [
            'registration_start_date' => '2027-01-31',
            'start_date' => '2027-03-10',
            'end_date' => '2027-03-11',
            'visibility' => 'unlisted',
            'registration_type' => 'invite_only',
            'approval_required' => false,
            'timezone' => 'Africa/Cairo',
        ]);
        unset($payload['registration_deadline']);

        $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
            ->assertCreated()
            ->assertJsonPath('data.registration_start_date', '2027-01-31')
            ->assertJsonPath('data.registration_deadline', '2027-02-28')
            ->assertJsonPath('data.visibility', 'unlisted')
            ->assertJsonPath('data.registration_type', 'invite_only')
            ->assertJsonPath('data.approval_required', false)
            ->assertJsonPath('data.timezone', 'Africa/Cairo');
    }

    public function test_explicit_nullable_values_are_not_replaced_by_defaults(): void
    {
        $venue = $this->createVenue();
        $payload = $this->tournamentPayload($venue, [
            'visibility' => null,
            'registration_type' => null,
            'registration_start_date' => null,
            'timezone' => null,
            'start_date' => null,
            'end_date' => null,
            'check_in_time' => null,
            'first_match_time' => null,
            'last_match_time' => null,
            'checkout_time' => null,
            'support_contact' => null,
            'contact_email' => null,
            'dress_type' => null,
            'refund_policy' => null,
        ]);
        unset($payload['registration_deadline']);

        $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
            ->assertCreated()
            ->assertJsonPath('data.visibility', null)
            ->assertJsonPath('data.registration_type', null)
            ->assertJsonPath('data.registration_start_date', null)
            ->assertJsonPath('data.registration_deadline', null)
            ->assertJsonPath('data.timezone', null)
            ->assertJsonPath('data.support_contact', null)
            ->assertJsonPath('data.contact_email', null);
    }

    public function test_missing_organizer_timezone_blocks_omitted_timezone_default(): void
    {
        $this->owner->forceFill(['timezone' => null])->save();
        $payload = $this->tournamentPayload($this->createVenue());
        unset($payload['timezone']);

        $response = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
            ->assertUnprocessable();
        $this->assertValidationFields($response, ['timezone']);

        $this->owner->forceFill(['timezone' => 'Mars/Olympus'])->save();
        $payload = $this->tournamentPayload($this->createVenue());
        unset($payload['timezone']);
        $response = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
            ->assertUnprocessable();
        $this->assertValidationFields($response, ['timezone']);

        $payload = $this->tournamentPayload($this->createVenue());
        unset($payload['registration_start_date'], $payload['registration_deadline']);
        $response = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
            ->assertUnprocessable();
        $this->assertValidationFields($response, ['timezone']);

        $this->assertDatabaseMissing('competitions', ['name' => 'Quick Create Tournament']);
    }

    public function test_invalid_supplied_values_and_partial_duration_still_fail_validation(): void
    {
        $venue = $this->createVenue();
        $payload = $this->tournamentPayload($venue, [
            'visibility' => 'hidden',
            'registration_type' => 'automatic',
            'start_date' => 'not-a-date',
            'first_match_time' => '25:30',
            'contact_email' => 'not-an-email',
        ]);
        $response = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
            ->assertUnprocessable();
        $this->assertValidationFields($response, [
            'visibility', 'registration_type', 'start_date', 'first_match_time', 'contact_email',
        ]);

        $response = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $this->tournamentPayload($venue, ['estimated_match_value' => 30]))
            ->assertUnprocessable();
        $this->assertValidationFields($response, ['estimated_match_type']);

        $response = $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $this->tournamentPayload($venue, [
                'start_date' => '2027-06-10',
                'end_date' => '2027-06-09',
                'registration_start_date' => '2027-06-08',
                'registration_deadline' => '2027-06-07',
            ]))
            ->assertUnprocessable();
        $this->assertValidationFields($response, ['end_date', 'registration_deadline']);
    }

    public function test_quick_create_tournament_generation_fills_missing_schedule_values(): void
    {
        $this->owner->forceFill(['timezone' => 'Africa/Cairo'])->save();
        $venue = $this->createVenue();
        $payload = $this->tournamentPayload($venue);
        $this->omitQuickCreateFields($payload);
        $competitionId = (int) $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
            ->assertCreated()
            ->json('data.id');
        $competition = Competition::query()->findOrFail($competitionId);

        $playerIds = [];
        foreach (['Schedule Player One', 'Schedule Player Two'] as $name) {
            $playerUser = User::factory()->create();
            $player = $playerUser->player()->create(['full_name' => $name]);
            $playerIds[] = $player->id;
            $competition->registrations()->create([
                'user_id' => $playerUser->id,
                'status' => 'approved',
                'entry_fee_amount' => '0.00',
                'currency' => null,
            ]);
        }

        $localBefore = CarbonImmutable::now('Africa/Cairo');
        $this->actingAsApi($this->owner)
            ->postJson('/api/organizer/matches/generate', [
                'competition_id' => $competitionId,
                'matches' => [[
                    'match_number' => 1,
                    'round_number' => 1,
                    'round_type' => 'final',
                    'player_1_id' => $playerIds[0],
                    'player_2_id' => $playerIds[1],
                    'is_player_2_bye' => false,
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.schedule.timezone', 'Africa/Cairo')
            ->assertJsonPath('data.schedule.estimated_match_duration_minutes', 60)
            ->assertJsonPath('data.schedule.scheduled_match_count', 1)
            ->assertJsonPath('data.schedule.timestamps_are_planned', true);

        $competition->refresh();
        $this->assertSame('Africa/Cairo', $competition->timezone);
        $this->assertSame($localBefore->toDateString(), $competition->start_date->toDateString());
        $this->assertSame(60, (int) $competition->estimated_match_value);
        $this->assertSame('minute', $competition->estimated_match_type);
        $this->assertSame(1, $competition->matches()->count());
        $this->assertTrue((bool) $competition->fresh()->is_match_generated);
        $this->assertSame('match_generated', $competition->fresh()->process_status);
    }

    public function test_league_omission_fields_receive_defaults_while_essential_fields_remain_present(): void
    {
        $this->owner->forceFill(['timezone' => 'Asia/Muscat'])->save();
        $payload = $this->tournamentPayload($this->createVenue(), ['type' => 'league']);
        unset($payload['format']);
        $payload = array_merge($payload, [
            'season_name' => 'Spring 2027',
            'match_days' => ['Tue', 'Thu'],
            'match_frequency' => 'Weekly',
            'break_weeks' => 2,
            'rounds' => 4,
            'points_system' => ['win' => 3, 'draw' => 1, 'loss' => 0],
        ]);
        foreach ([
            'visibility', 'registration_type', 'approval_required', 'registration_start_date',
            'registration_deadline', 'start_date', 'end_date', 'timezone', 'check_in_time',
            'first_match_time', 'last_match_time', 'checkout_time', 'support_contact',
            'contact_email', 'dress_type', 'refund_policy',
        ] as $field) {
            unset($payload[$field]);
        }

        $this->actingAsApi($this->owner)
            ->postJson('/api/competitions', $payload)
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
            ->assertJsonPath('data.checkout_time', null);
    }

    private function omitQuickCreateFields(array &$payload): void
    {
        foreach ([
            'visibility', 'registration_type', 'approval_required', 'registration_start_date',
            'registration_deadline', 'start_date', 'end_date', 'timezone', 'check_in_time',
            'first_match_time', 'last_match_time', 'checkout_time', 'support_contact',
            'contact_email', 'dress_type', 'refund_policy',
        ] as $field) {
            unset($payload[$field]);
        }
    }

    private function tournamentPayload(Venue $venue, array $overrides = []): array
    {
        return array_merge([
            'type' => 'tournament',
            'status' => 'draft',
            'name' => 'Quick Create Tournament',
            'description' => 'A tournament created with approved optional field defaults.',
            'country_id' => $this->country->id,
            'city' => 'Cairo',
            'visibility' => 'public',
            'game_type' => 'Pool',
            'discipline' => '9-Ball',
            'ruleset' => 'World Pool Rules',
            'format' => 'single_elimination',
            'win_condition_type' => 'race_to',
            'race_to' => 5,
            'handicap' => false,
            'division' => 'Open',
            'break_format' => 'Alternate Break',
            'max_players' => 32,
            'start_date' => now()->addDays(20)->toDateString(),
            'end_date' => now()->addDays(22)->toDateString(),
            'registration_start_date' => now()->addDay()->toDateString(),
            'registration_deadline' => now()->addDays(10)->toDateString(),
            'timezone' => 'Africa/Cairo',
            'check_in_time' => '09:00',
            'first_match_time' => '10:00',
            'last_match_time' => '20:00',
            'checkout_time' => '21:00',
            'registration_type' => 'open',
            'approval_required' => false,
            'entry_fee' => '0.00',
            'prize_pool' => '0.00',
            'currency' => 'GBP',
            'prize_notes' => 'No cash prizes.',
            'refund_policy' => 'No fees collected.',
            'rules' => 'Standard 9-Ball rules apply.',
            'dress_type' => 'Smart casual',
            'welcome_message' => 'Welcome to the tournament.',
            'contact_email' => $this->owner->email,
            'support_contact' => '+10000000000',
            'primary_venue_id' => $venue->id,
            'venues' => [$venue->id],
            'cover' => UploadedFile::fake()->image('quick-create-cover.png'),
        ], $overrides);
    }

    private function createVenue(): Venue
    {
        return $this->organizer->venues()->create([
            'country_id' => $this->country->id,
            'name' => 'Quick Create Venue '.uniqid(),
            'city' => 'Cairo',
            'address' => 'Street 1',
            'table_count' => 4,
        ]);
    }

    /** @param list<string> $fields */
    private function assertValidationFields($response, array $fields): void
    {
        foreach ($fields as $field) {
            $response->assertJsonFragment(['field' => $field]);
        }
    }
}
