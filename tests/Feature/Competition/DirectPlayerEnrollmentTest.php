<?php

namespace Tests\Feature\Competition;

use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\Registration\CompetitionRegistration;
use App\Models\Regions\Country;
use App\Models\Subscription;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Models\Venue\Venue;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DirectPlayerEnrollmentTest extends TestCase
{
    private User $organizerUser;
    private Organizer $organizer;
    private Country $country;
    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        Queue::fake();

        $this->country = Country::query()->create([
            'name' => 'Enrollment Country '.uniqid(),
            'iso2' => strtoupper(fake()->unique()->lexify('??')),
            'iso3' => strtoupper(fake()->unique()->lexify('???')),
            'is_active' => true,
        ]);
        $this->organizerUser = User::factory()->create(['is_organizer' => true]);
        $this->organizer = Organizer::query()->create([
            'user_id' => $this->organizerUser->id,
            'country_id' => $this->country->id,
            'name' => 'Enrollment Organizer',
            'email' => $this->organizerUser->email,
            'phone' => '+10000000000',
            'logo' => 'organizers/enrollment.png',
            'established_at' => 2020,
        ]);
        $this->venue = $this->organizer->venues()->create([
            'country_id' => $this->country->id,
            'name' => 'Enrollment Venue',
            'city' => 'Cairo',
            'address' => 'Street 1',
            'table_count' => 4,
        ]);
    }

    public function test_tournament_creation_enrolls_players_as_approved_without_fake_payment_records(): void
    {
        $first = $this->createPlayer('Mariam Direct');
        $second = $this->createPlayer('Omar Direct');

        $response = $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $this->validPayload('tournament', [
                'entry_fee' => '25.00',
                'accepted_payment_methods' => ['cash', 'bank_transfer'],
                'player_ids' => [$first->id, $second->id],
            ]), $this->apiHeaders())
            ->assertCreated()
            ->assertJsonPath('data.type', 'tournament')
            ->assertJsonPath('data.approved_players_count', 2);

        $competitionId = (int) $response->json('data.id');
        foreach ([$first, $second] as $player) {
            $registration = CompetitionRegistration::query()
                ->where('competition_id', $competitionId)
                ->where('user_id', $player->user_id)
                ->firstOrFail();
            $this->assertSame('approved', $registration->status);
            $this->assertSame(CompetitionRegistration::SOURCE_ORGANIZER_DIRECT, $registration->registration_source);
            $this->assertNull($registration->payment_method);
            $this->assertNotNull($registration->payment_waived_at);
            $this->assertSame($this->organizerUser->id, $registration->payment_waived_by);
            $this->assertSame('25.00', $registration->entry_fee_amount);
            $this->assertSame('GBP', $registration->currency);
            $this->assertDatabaseHas('registration_status_history', [
                'registration_id' => $registration->id,
                'from_status' => null,
                'to_status' => 'approved',
                'changed_by' => $this->organizerUser->id,
            ]);
            $this->assertDatabaseMissing('registration_payment_proofs', ['registration_id' => $registration->id]);
        }

        $this->assertDatabaseMissing('competition_registrations', [
            'competition_id' => $competitionId,
            'status' => 'pending',
        ]);
        $this->assertSame(1, $first->fresh()->tournaments);
        $this->assertSame(1, $second->fresh()->tournaments);

        $registration = CompetitionRegistration::query()->where('competition_id', $competitionId)->firstOrFail();
        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/registrations/'.$registration->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.registration_source', 'organizer_direct')
            ->assertJsonPath('data.payment_method', null)
            ->assertJsonPath('data.payment_waived', true);

        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/competitions/'.$competitionId.'/players?per_page=50&page=1')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.data.0.id', $first->id)
            ->assertJsonPath('data.data.0.name', 'Mariam Direct');
    }

    public function test_league_creation_supports_direct_players_and_creation_without_selection(): void
    {
        $player = $this->createPlayer('League Direct');
        $league = $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $this->validPayload('league', ['player_ids' => [$player->id]]), $this->apiHeaders())
            ->assertCreated()
            ->assertJsonPath('data.type', 'league')
            ->assertJsonPath('data.format', 'round_robin')
            ->assertJsonPath('data.approved_players_count', 1);

        $this->assertDatabaseHas('competition_registrations', [
            'competition_id' => $league->json('data.id'),
            'user_id' => $player->user_id,
            'status' => 'approved',
            'registration_source' => 'organizer_direct',
        ]);

        $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $this->validPayload('league', ['player_ids' => []]), $this->apiHeaders())
            ->assertCreated()
            ->assertJsonPath('data.approved_players_count', 0);
        $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $this->validPayload('tournament'), $this->apiHeaders())
            ->assertCreated()
            ->assertJsonPath('data.approved_players_count', 0);
    }

    public function test_tournament_and_league_updates_add_remove_and_preserve_unchanged_registrations(): void
    {
        $players = [
            $this->createPlayer('Roster One'),
            $this->createPlayer('Roster Two'),
            $this->createPlayer('Roster Three'),
            $this->createPlayer('Roster Four'),
        ];

        foreach (['tournament', 'league'] as $type) {
            $competition = $this->createCompetition($type, ['max_players' => 3]);
            $this->actingAsApi($this->organizerUser)
                ->patchJson('/api/competitions/'.$competition->id, [
                    'player_ids_to_add' => [$players[0]->id, $players[1]->id, $players[2]->id],
                ])
                ->assertOk()
                ->assertJsonPath('data.approved_players_count', 3);

            $unchanged = CompetitionRegistration::query()
                ->where('competition_id', $competition->id)
                ->where('user_id', $players[0]->user_id)
                ->firstOrFail();
            $removed = CompetitionRegistration::query()
                ->where('competition_id', $competition->id)
                ->where('user_id', $players[1]->user_id)
                ->firstOrFail();

            $this->actingAsApi($this->organizerUser)
                ->patchJson('/api/competitions/'.$competition->id, ['name' => 'Ordinary settings edit'])
                ->assertOk()
                ->assertJsonPath('data.approved_players_count', 3);
            $this->assertSame($unchanged->id, $unchanged->fresh()->id);

            $this->actingAsApi($this->organizerUser)
                ->patchJson('/api/competitions/'.$competition->id, [
                    'name' => 'Roster updated',
                    'player_ids_to_add' => [$players[3]->id],
                    'player_ids_to_remove' => [$players[1]->id],
                ])
                ->assertOk()
                ->assertJsonPath('data.approved_players_count', 3);

            $this->assertSame($unchanged->id, $unchanged->fresh()->id);
            $this->assertSame('rejected', $removed->fresh()->status);
            $this->assertDatabaseHas('competition_registrations', [
                'competition_id' => $competition->id,
                'user_id' => $players[3]->user_id,
                'status' => 'approved',
                'registration_source' => 'organizer_direct',
            ]);
            $this->assertSame(0, CompetitionRegistration::query()
                ->where('competition_id', $competition->id)
                ->where('user_id', $players[1]->user_id)
                ->whereIn('status', CompetitionRegistration::ACTIVE_STATUSES)
                ->count());
        }
    }

    public function test_selection_validation_capacity_and_authorization_prevent_partial_changes(): void
    {
        $valid = $this->createPlayer('Eligible Player');
        $blocked = $this->createPlayer('Blocked Player');
        $blocked->forceFill(['admin_blocked' => true])->save();
        $competition = $this->createCompetition('tournament', ['max_players' => 2]);

        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_add' => [$valid->id, $blocked->id]])
            ->assertUnprocessable();
        $this->assertDatabaseCount('competition_registrations', 0);

        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_add' => [999999]])
            ->assertUnprocessable();
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_add' => [$valid->id, $valid->id]])
            ->assertUnprocessable();

        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_add' => [$valid->id]])
            ->assertOk();
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_add' => [$valid->id]])
            ->assertStatus(409);

        $another = $this->createPlayer('Another Eligible');
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_add' => [$another->id, $blocked->id]])
            ->assertUnprocessable();
        $this->assertDatabaseMissing('competition_registrations', [
            'competition_id' => $competition->id,
            'user_id' => $another->user_id,
        ]);

        $otherOrganizerUser = User::factory()->create(['is_organizer' => true]);
        Organizer::query()->create([
            'user_id' => $otherOrganizerUser->id,
            'country_id' => $this->country->id,
            'name' => 'Other Enrollment Organizer',
            'email' => $otherOrganizerUser->email,
            'phone' => '+10000000001',
            'logo' => 'organizers/other-enrollment.png',
            'established_at' => 2020,
        ]);
        $this->actingAsApi($otherOrganizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_add' => [$another->id]])
            ->assertForbidden();
        $this->actingAsApi($valid->user)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_add' => [$another->id]])
            ->assertForbidden();
    }

    public function test_capacity_failure_rolls_back_tournament_and_initial_roster(): void
    {
        $first = $this->createPlayer('Capacity One');
        $second = $this->createPlayer('Capacity Two');
        $third = $this->createPlayer('Capacity Three');
        $before = Competition::query()->count();

        $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $this->validPayload('tournament', [
                'max_players' => 2,
                'player_ids' => [$first->id, $second->id, $third->id],
            ]), $this->apiHeaders())
            ->assertStatus(409);

        $this->assertSame($before, Competition::query()->count());
        $this->assertDatabaseCount('competition_registrations', 0);
    }

    public function test_roster_edit_respects_the_competitions_subscription_player_limit(): void
    {
        $package = SubscriptionPackage::query()->create([
            'group_key' => 'individual',
            'name' => 'Enrollment Limit',
            'price' => 10,
            'duration_unit' => 'months',
            'duration_value' => 1,
            'number_of_competitions' => 5,
            'max_players_per_competition' => 2,
            'is_active' => true,
        ]);
        $subscription = Subscription::query()->create([
            'user_id' => $this->organizerUser->id,
            'organizer_id' => $this->organizer->id,
            'subscription_package_id' => $package->id,
            'package_price' => 10,
            'status' => 'active',
            'max_players_per_competition' => 2,
        ]);
        $competition = $this->createCompetition('league', ['max_players' => 4]);
        $competition->update(['subscription_id' => $subscription->id]);
        $players = [
            $this->createPlayer('Subscription Limit One'),
            $this->createPlayer('Subscription Limit Two'),
            $this->createPlayer('Subscription Limit Three'),
        ];

        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, [
                'player_ids_to_add' => array_map(fn (Player $player) => $player->id, $players),
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('competition_registrations', 0);
    }

    public function test_ineligible_initial_player_rolls_back_competition_creation(): void
    {
        $valid = $this->createPlayer('Initial Eligible');
        $blocked = $this->createPlayer('Initial Blocked');
        $blocked->forceFill(['admin_blocked' => true])->save();
        $before = Competition::query()->count();

        $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $this->validPayload('league', [
                'player_ids' => [$valid->id, $blocked->id],
            ]), $this->apiHeaders())
            ->assertUnprocessable();

        $this->assertSame($before, Competition::query()->count());
        $this->assertDatabaseCount('competition_registrations', 0);
    }

    public function test_roster_removal_is_blocked_after_fixture_generation_and_for_unwaived_paid_history(): void
    {
        $player = $this->createPlayer('Fixture Player');
        $competition = $this->createCompetition('tournament');
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_add' => [$player->id]])
            ->assertOk();
        $registration = CompetitionRegistration::query()->where('competition_id', $competition->id)->firstOrFail();
        $competition->forceFill(['is_match_generated' => true])->save();

        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_remove' => [$player->id]])
            ->assertStatus(409);
        $this->assertSame('approved', $registration->fresh()->status);

        $paidPlayer = $this->createPlayer('Paid Player');
        $paidCompetition = $this->createCompetition('league', ['entry_fee' => '12.00', 'currency' => 'GBP']);
        $paidRegistration = CompetitionRegistration::query()->create([
            'competition_id' => $paidCompetition->id,
            'user_id' => $paidPlayer->user_id,
            'status' => 'approved',
            'payment_method' => 'cash',
            'payment_instructions_sent_at' => now(),
            'cash_received_at' => now(),
            'cash_received_by' => $this->organizerUser->id,
            'entry_fee_amount' => '12.00',
            'currency' => 'GBP',
            'approved_at' => now(),
        ]);

        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$paidCompetition->id, [
                'name' => 'This update must roll back',
                'player_ids_to_remove' => [$paidPlayer->id],
            ])
            ->assertStatus(409);
        $this->assertSame('approved', $paidRegistration->fresh()->status);
        $this->assertNotNull($paidRegistration->fresh()->cash_received_at);
        $this->assertSame('League Roster', $paidCompetition->fresh()->name);

        $waivedPlayer = $this->createPlayer('Waived Paid Player');
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$paidCompetition->id, ['player_ids_to_add' => [$waivedPlayer->id]])
            ->assertOk();
        $waivedRegistration = CompetitionRegistration::query()
            ->where('competition_id', $paidCompetition->id)
            ->where('user_id', $waivedPlayer->user_id)
            ->firstOrFail();
        $this->assertNotNull($waivedRegistration->payment_waived_at);
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$paidCompetition->id, ['player_ids_to_remove' => [$waivedPlayer->id]])
            ->assertOk();
        $this->assertSame('rejected', $waivedRegistration->fresh()->status);
        $this->assertNotNull($waivedRegistration->fresh()->payment_waived_at);
        $this->assertNull($waivedRegistration->fresh()->payment_method);
    }

    public function test_existing_player_list_search_is_reused_with_profile_ids_and_pagination(): void
    {
        $first = $this->createPlayer('Searchable Ahmed One');
        $second = $this->createPlayer('Searchable Ahmed Two');
        $this->createPlayer('Different Name');

        $response = $this->getJson('/api/players?search=searchable%20ahmed&per_page=1&page=1')
            ->assertOk()
            ->assertJsonPath('success', 1)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.per_page', 1)
            ->assertJsonPath('data.current_page', 1)
            ->assertJsonPath('data.data.0.id', $first->id)
            ->assertJsonPath('data.data.0.full_name', 'Searchable Ahmed One');
        $this->assertArrayHasKey('image', $response->json('data.data.0'));

        $this->getJson('/api/players?search=searchable%20ahmed&per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $second->id);
    }

    public function test_manual_names_create_distinct_unicode_placeholders_and_create_retry_is_idempotent(): void
    {
        $registered = $this->createPlayer('Registered Roster Player');
        $payload = $this->validPayload('tournament', [
            'player_ids' => [$registered->id],
            'player_names' => ['  أحمد   حسن  ', 'أحمد حسن'],
        ]);
        $headers = array_merge($this->apiHeaders(), ['Idempotency-Key' => 'placeholder-create-retry-001']);

        $first = $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $payload, $headers)
            ->assertCreated()
            ->assertJsonPath('data.approved_players_count', 3)
            ->assertJsonPath('data.participants.0.is_placeholder', false)
            ->assertJsonPath('data.participants.1.name', 'أحمد حسن')
            ->assertJsonPath('data.participants.1.is_placeholder', true)
            ->assertJsonPath('data.participants.1.registration_source', 'organizer_direct')
            ->assertJsonPath('data.participants.2.name', 'أحمد حسن')
            ->assertJsonPath('data.participants.2.is_placeholder', true);

        $competitionId = (int) $first->json('data.id');
        $placeholders = User::query()->where('is_placeholder', true)->orderBy('id')->get();
        $this->assertCount(2, $placeholders);
        $this->assertCount(2, $placeholders->pluck('email')->unique());
        $this->assertNotSame($first->json('data.participants.1.player_id'), $first->json('data.participants.2.player_id'));
        foreach ($placeholders as $placeholder) {
            $this->assertSame('ACTIVE', $placeholder->status);
            $this->assertSame('user', $placeholder->type);
            $this->assertNull($placeholder->password);
            $this->assertNull($placeholder->email_verified_at);
            $this->assertStringEndsWith('@placeholder.cuearena.invalid', $placeholder->email);
            $this->assertSame(0, $placeholder->tokens()->count());
            $this->assertTrue($placeholder->player->is_placeholder);
            $this->assertSame($this->country->id, $placeholder->player->country_id);
            $this->assertSame(0, $placeholder->notifications()->count());
            $this->assertDatabaseHas('competition_registrations', [
                'competition_id' => $competitionId,
                'user_id' => $placeholder->id,
                'status' => 'approved',
                'registration_source' => 'organizer_direct',
            ]);
        }

        $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $payload, $headers)
            ->assertCreated()
            ->assertJsonPath('data.id', $competitionId)
            ->assertJsonPath('data.approved_players_count', 3);
        $this->assertSame(2, User::query()->where('is_placeholder', true)->count());
        $this->assertSame(3, CompetitionRegistration::query()->where('competition_id', $competitionId)->count());
        $this->assertDatabaseHas('competition_submission_keys', [
            'organizer_id' => $this->organizer->id,
            'key' => 'placeholder-create-retry-001',
        ]);
    }

    public function test_manual_name_create_requires_a_key_and_changed_payload_with_same_key_conflicts(): void
    {
        $before = Competition::query()->count();
        $usersBefore = User::query()->count();
        $payload = $this->validPayload('league', ['player_names' => ['Guest One']]);

        $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $payload, $this->apiHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.field', 'Idempotency-Key');
        $this->assertSame($before, Competition::query()->count());
        $this->assertSame($usersBefore, User::query()->count());

        $headers = array_merge($this->apiHeaders(), ['Idempotency-Key' => 'placeholder-create-conflict-001']);
        $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $payload, $headers)
            ->assertCreated();
        $this->actingAsApi($this->organizerUser)
            ->post('/api/competitions', $this->validPayload('league', ['player_names' => ['Guest Two']]), $headers)
            ->assertStatus(409);
        $this->assertSame(1, User::query()->where('is_placeholder', true)->count());
    }

    public function test_manual_roster_edit_requires_key_is_idempotent_and_placeholders_are_hidden_from_global_players(): void
    {
        $competition = $this->createCompetition('tournament');
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_names_to_add' => [' Guest Player ']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.field', 'Idempotency-Key');

        $headers = array_merge($this->apiHeaders(), ['Idempotency-Key' => 'placeholder-edit-retry-001']);
        $payload = ['player_names_to_add' => [' Guest   Player ']];
        $first = $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, $payload, $headers)
            ->assertOk()
            ->assertJsonPath('data.approved_players_count', 1)
            ->assertJsonPath('data.participants.0.name', 'Guest Player')
            ->assertJsonPath('data.participants.0.is_placeholder', true)
            ->assertJsonPath('data.participants.0.status', 'approved');

        $registrationId = $first->json('data.participants.0.registration_id');
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, $payload, $headers)
            ->assertOk()
            ->assertJsonPath('data.participants.0.registration_id', $registrationId);
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_names_to_add' => ['Changed Name']], $headers)
            ->assertStatus(409);
        $this->assertSame(1, User::query()->where('is_placeholder', true)->count());
        $this->assertSame(1, CompetitionRegistration::query()->where('competition_id', $competition->id)->count());

        $participantId = (int) $first->json('data.participants.0.player_id');
        $this->getJson('/api/competitions/'.$competition->id.'/players')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $participantId)
            ->assertJsonPath('data.data.0.is_placeholder', true);
        $this->getJson('/api/players?per_page=50')
            ->assertOk()
            ->assertJsonPath('data.total', 0);
        $this->getJson('/api/players/'.$participantId)->assertNotFound();
        $home = $this->getJson('/api/home')->assertOk();
        $homeStats = collect($home->json('data.stats'))->keyBy('key');
        $this->assertSame(0, $homeStats->get('players')['value']);
        $this->assertSame(0, $homeStats->get('countries')['value']);
        $this->assertSame([], $home->json('data.popular_players'));

        $this->postJson('/api/auth/login', [
            'email' => User::query()->where('is_placeholder', true)->value('email'),
            'password' => 'anything',
        ])->assertUnauthorized();
        $this->postJson('/api/auth/register', [
            'name' => 'Reserved Namespace',
            'email' => 'real-account@placeholder.cuearena.invalid',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable();

        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_ids_to_remove' => [$participantId]])
            ->assertOk()
            ->assertJsonPath('data.approved_players_count', 0);
        $this->assertDatabaseHas('users', ['id' => User::query()->where('is_placeholder', true)->value('id'), 'is_placeholder' => true]);
        $this->assertDatabaseHas('players', ['id' => $participantId, 'is_placeholder' => true]);
        $this->assertDatabaseHas('competition_registrations', [
            'competition_id' => $competition->id,
            'status' => 'rejected',
            'registration_source' => 'organizer_direct',
        ]);
    }

    public function test_admin_user_and_player_surfaces_exclude_placeholder_accounts(): void
    {
        $competition = $this->createCompetition('tournament');
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_names_to_add' => ['Admin Hidden Guest']], [
                'Idempotency-Key' => 'placeholder-admin-filter-001',
            ])
            ->assertOk();
        $placeholder = User::query()->where('is_placeholder', true)->firstOrFail();
        $placeholderPlayer = $placeholder->player()->firstOrFail();

        $admin = User::factory()->create(['type' => 'admin', 'status' => 'ACTIVE']);
        $this->withoutVite();
        $usersPage = $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
        $this->assertNotContains($placeholder->id, $usersPage->viewData('users')->getCollection()->pluck('id')->all());
        $this->assertSame(1, $usersPage->viewData('stats')[0]['value']);
        $usersPage->assertDontSee($placeholder->email);

        $playersPage = $this->actingAs($admin)->get(route('admin.players.index'))->assertOk();
        $this->assertNotContains($placeholderPlayer->id, $playersPage->viewData('players')->getCollection()->pluck('id')->all());
        $this->assertSame(0, $playersPage->viewData('stats')['total']);
        $playersPage->assertDontSee($placeholder->name);
        $this->actingAs($admin)->get(route('admin.users.show', $placeholder))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.users.edit', $placeholder))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.players.show', $placeholderPlayer))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.players.edit', $placeholderPlayer))->assertNotFound();
        $this->actingAsApi($admin)
            ->postJson('/api/admin/players/'.$placeholderPlayer->id.'/verify')
            ->assertNotFound();
    }

    public function test_placeholder_profiles_are_not_available_to_invitation_challenge_or_article_player_selectors(): void
    {
        $competition = $this->createCompetition('tournament', ['registration_type' => 'invite_only']);
        $this->actingAsApi($this->organizerUser)
            ->patchJson('/api/competitions/'.$competition->id, ['player_names_to_add' => ['Selection Hidden Guest']], [
                'Idempotency-Key' => 'placeholder-selection-filter-001',
            ])
            ->assertOk();
        $placeholder = User::query()->where('is_placeholder', true)->firstOrFail();
        $placeholderPlayer = $placeholder->player()->firstOrFail();

        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/competitions/'.$competition->id.'/invitable-players')
            ->assertOk()
            ->assertJsonPath('data.total', 0);

        $realOpponent = $this->createPlayer('Real Challenge Opponent');
        $challengeResponse = $this->actingAsApi($realOpponent->user)->postJson('/api/challenges', [
            'player_2_id' => $placeholderPlayer->id,
            'discipline' => '9-Ball',
            'win_condition_type' => 'best_of',
            'best_of' => 3,
            'break_format' => 'alternate_break',
            'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
        ]);
        $challengeResponse->assertUnprocessable();

        $this->actingAsApi($this->organizerUser)
            ->postJson('/api/organizer/articles', [
                'redirect_type' => 'player',
                'redirect_player_id' => $placeholderPlayer->id,
            ])
            ->assertUnprocessable();
    }

    public function test_manual_player_names_reject_blank_control_and_overlength_values(): void
    {
        $competition = $this->createCompetition('league');
        $usersBefore = User::query()->count();
        foreach ([['   '], ["Bad\nName"], [str_repeat('a', 256)]] as $names) {
            $this->actingAsApi($this->organizerUser)
                ->patchJson('/api/competitions/'.$competition->id, ['player_names_to_add' => $names], [
                    'Idempotency-Key' => 'placeholder-invalid-'.count(CompetitionRegistration::query()->get()).'-'.strlen($names[0]),
                ])
                ->assertUnprocessable();
        }
        $this->assertSame($usersBefore, User::query()->count());
        $this->assertDatabaseCount('competition_registrations', 0);
    }

    private function createPlayer(string $name): Player
    {
        $user = User::factory()->create();
        return $user->player()->create(['full_name' => $name]);
    }

    private function createCompetition(string $type = 'tournament', array $overrides = []): Competition
    {
        return Competition::query()->create(array_merge([
            'organizer_id' => $this->organizer->id,
            'type' => $type,
            'name' => ucfirst($type).' Roster',
            'status' => 'draft',
            'process_status' => 'waiting_registration',
            'win_condition_type' => 'race_to',
            'race_to' => 5,
            'format' => $type === 'league' ? 'round_robin' : 'single_elimination',
            'max_players' => 8,
            'entry_fee' => '0.00',
            'currency' => 'GBP',
            'registration_type' => 'open',
            'approval_required' => false,
        ], $overrides));
    }

    private function validPayload(string $type, array $overrides = []): array
    {
        $startDate = now()->addDays(20)->toDateString();
        $payload = [
            'type' => $type,
            'status' => 'draft',
            'name' => ucfirst($type).' Enrollment Test',
            'description' => 'Enrollment integration test competition.',
            'country_id' => $this->country->id,
            'city' => 'Cairo',
            'visibility' => 'public',
            'game_type' => 'Pool',
            'discipline' => '9-Ball',
            'ruleset' => 'World Pool Rules',
            'win_condition_type' => 'race_to',
            'race_to' => 5,
            'rounds' => 1,
            'points_system' => ['win' => 3, 'draw' => 1, 'loss' => 0],
            'handicap' => false,
            'division' => 'Open',
            'break_format' => 'Alternate Break',
            'max_players' => 8,
            'start_date' => $startDate,
            'end_date' => now()->addDays(22)->toDateString(),
            'registration_start_date' => now()->toDateString(),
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
            'welcome_message' => 'Welcome to the competition.',
            'contact_email' => $this->organizerUser->email,
            'support_contact' => '+10000000000',
            'primary_venue_id' => $this->venue->id,
            'venues' => [$this->venue->id],
            'cover' => UploadedFile::fake()->image('enrollment-cover.png'),
        ];

        if ($type === 'tournament') {
            $payload['format'] = 'single_elimination';
        } else {
            $payload['season_name'] = 'Spring 2026';
            $payload['match_days'] = ['Tue', 'Thu'];
            $payload['match_frequency'] = 'Weekly';
            $payload['break_weeks'] = 2;
        }

        return array_merge($payload, $overrides);
    }
}
