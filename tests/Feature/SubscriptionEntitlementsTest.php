<?php

namespace Tests\Feature;

use App\Models\Organizer\Organizer;
use App\Models\Regions\Country;
use App\Models\Subscription;
use App\Models\SubscriptionPackage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubscriptionEntitlementsTest extends TestCase
{
    private User $admin;
    private User $user;
    private Country $country;
    private SubscriptionPackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        $this->admin = User::factory()->create(['type' => 'admin']);
        $this->user = User::factory()->create();
        $this->country = Country::create(['name' => 'Test Country', 'iso2' => 'XY', 'iso3' => 'XYZ', 'is_active' => true]);
        $this->package = SubscriptionPackage::create(['group_key' => 'individual', 'name' => 'Test', 'price' => 20, 'duration_unit' => 'months', 'duration_value' => 1, 'number_of_competitions' => 2, 'max_players_per_competition' => 16, 'is_active' => true]);
    }

    public function test_approval_creates_incomplete_organizer_snapshots_assigned_package_and_preserves_player(): void
    {
        $this->user->player()->create(['full_name' => 'Existing Player']);
        $other = SubscriptionPackage::create(['group_key' => 'individual', 'name' => 'Other', 'price' => 30, 'duration_unit' => 'months', 'duration_value' => 1, 'number_of_competitions' => 4, 'max_players_per_competition' => 32, 'allow_multiple_scoreboard_devices' => true, 'is_active' => false]);
        $id = $this->actingAsApi($this->user)->postJson('/api/package-requests', ['requested_package_id' => $this->package->id])->assertCreated()->json('data.id');
        $this->actingAsApi($this->admin)->patchJson("/api/admin/package-requests/$id/read", ['read' => true])->assertOk();
        $response = $this->postJson("/api/admin/package-requests/$id/approve", ['subscription_package_id' => $other->id])->assertOk()
            ->assertJsonPath('data.requested_package_id', $this->package->id)->assertJsonPath('data.assigned_package_id', $other->id)
            ->assertJsonPath('data.subscription.number_of_competitions', 4)->assertJsonPath('data.subscription.number_of_used_competitions', 0)
            ->assertJsonPath('data.subscription.remaining_competitions', 4)->assertJsonPath('data.subscription.max_players_per_competition', 32)
            ->assertJsonPath('data.subscription.allow_multiple_scoreboard_devices', true);
        $organizer = $this->user->fresh()->organizer;
        $this->assertNotNull($organizer);
        $this->assertNull($organizer->country_id);
        $this->assertNull($organizer->phone);
        $this->assertTrue($this->user->fresh()->is_organizer);
        $this->assertFalse($this->user->fresh()->organizer_profile_complete);
        $this->assertSame('Existing Player', $this->user->player->full_name);
        $this->assertSame($organizer->id, $response->json('data.subscription.organizer_id'));
        $this->assertSame($this->user->id, $response->json('data.subscription.user_id'));
        $this->assertNotNull($response->json('data.read_at'));
        $subscriptionId = $response->json('data.subscription.id');
        $other->update(['number_of_competitions' => 20, 'max_players_per_competition' => 128, 'allow_multiple_scoreboard_devices' => false]);
        $this->assertSame(4, Subscription::findOrFail($subscriptionId)->number_of_competitions);
        $this->assertSame(32, Subscription::findOrFail($subscriptionId)->max_players_per_competition);
        $this->assertTrue(Subscription::findOrFail($subscriptionId)->allow_multiple_scoreboard_devices);
        $this->actingAsApi($this->user)->getJson('/api/me/subscriptions')
            ->assertOk()->assertJsonPath('data.0.allow_multiple_scoreboard_devices', true);
        $this->assertDatabaseHas('admin_audits', ['action' => 'subscription.assigned', 'target_id' => $subscriptionId]);
        $this->actingAsApi($this->admin);
        $this->postJson("/api/admin/package-requests/$id/approve", ['subscription_package_id' => $other->id])->assertUnprocessable();
        $this->assertSame(1, $this->user->subscriptions()->count());
        $this->actingAsApi($this->user)->getJson('/api/organizer-profile')->assertOk()->assertJsonPath('data.organizer_profile_complete', false);
        $this->putJson('/api/organizer-profile', ['name' => 'Incomplete'])->assertUnprocessable();
        $this->postJson('/api/competitions', [])->assertForbidden();
        $this->putJson('/api/organizer-profile', ['country_id' => $this->country->id, 'name' => 'Completed', 'email' => $this->user->email, 'phone' => '123', 'logo' => UploadedFile::fake()->image('logo.png'), 'established_at' => 2020])->assertOk()->assertJsonPath('data.organizer_profile_complete', true);
        $this->assertTrue($this->user->fresh()->organizer_profile_complete);
    }

    public function test_direct_assignment_conflicts_replacement_and_soft_deleted_profile_preservation(): void
    {
        $this->package->update(['allow_multiple_scoreboard_devices' => true]);
        $organizer = Organizer::create(['user_id' => $this->user->id, 'name' => 'Keep', 'admin_blocked' => true]);
        $organizer->delete();
        $this->actingAsApi($this->user)->postJson('/api/admin/users/'.$this->user->id.'/assign-package', ['subscription_package_id' => $this->package->id])->assertForbidden();
        $this->actingAsApi($this->admin)->postJson('/api/admin/users/'.$this->user->id.'/assign-package', ['subscription_package_id' => $this->package->id])->assertCreated()->assertJsonPath('data.organizer_id', $organizer->id)
            ->assertJsonPath('data.allow_multiple_scoreboard_devices', true);
        $this->assertSame('Keep', $organizer->fresh()->name);
        $this->assertTrue($organizer->fresh()->admin_blocked);
        $this->assertSame(1, Organizer::withTrashed()->where('user_id', $this->user->id)->count());
        $this->actingAsApi($this->user)->getJson('/api/me/subscriptions')->assertOk()
            ->assertJsonPath('data.0.allow_multiple_scoreboard_devices', true);
        $old = $this->user->subscriptions()->first();
        $this->actingAsApi($this->admin);
        $this->postJson('/api/admin/users/'.$this->user->id.'/assign-package', ['subscription_package_id' => $this->package->id])->assertUnprocessable();
        $this->assertSame(1, $this->user->subscriptions()->count());
        $this->postJson('/api/admin/users/'.$this->user->id.'/assign-package', ['subscription_package_id' => $this->package->id, 'replace_existing' => true])->assertCreated();
        $this->assertSame('cancelled', $old->fresh()->status);
        $this->assertSame(2, $this->user->subscriptions()->count());
    }

    public function test_direct_assignment_snapshots_false_when_the_package_default_is_false(): void
    {
        $this->assertFalse($this->package->fresh()->allow_multiple_scoreboard_devices);

        $response = $this->actingAsApi($this->admin)->postJson('/api/admin/users/'.$this->user->id.'/assign-package', [
            'subscription_package_id' => $this->package->id,
        ])->assertCreated()->assertJsonPath('data.allow_multiple_scoreboard_devices', false);

        $this->assertFalse(Subscription::findOrFail($response->json('data.id'))->allow_multiple_scoreboard_devices);
        $this->actingAsApi($this->user)->getJson('/api/me/subscriptions')->assertOk()
            ->assertJsonPath('data.0.allow_multiple_scoreboard_devices', false);
    }

    public function test_admin_views_render_an_incomplete_organizer(): void
    {
        $id = $this->actingAsApi($this->admin)->postJson('/api/admin/users/'.$this->user->id.'/assign-package', ['subscription_package_id' => $this->package->id])->assertCreated()->json('data.organizer_id');
        $this->actingAs($this->admin)->get('/admin/organizers/'.$id)->assertOk();
        $this->get('/admin/users/'.$this->user->id)->assertOk();
    }

    public function test_failed_approval_is_atomic_and_legacy_subscriptions_remain_unknown(): void
    {
        $requestId = $this->actingAsApi($this->user)->postJson('/api/package-requests', ['requested_package_id' => $this->package->id])->assertCreated()->json('data.id');
        $this->package->update(['duration_unit' => 'invalid']);
        $this->actingAsApi($this->admin)->postJson("/api/admin/package-requests/$requestId/approve", ['subscription_package_id' => $this->package->id])->assertUnprocessable();
        $this->assertDatabaseHas('package_requests', ['id' => $requestId, 'status' => 'pending', 'subscription_id' => null]);
        $this->assertNull($this->user->fresh()->organizer);
        $this->assertFalse($this->user->fresh()->is_organizer);
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseMissing('admin_audits', ['action' => 'subscription.assigned']);
        $this->package->update(['duration_unit' => 'months']);
        $legacy = Subscription::create(['user_id' => $this->user->id, 'subscription_package_id' => $this->package->id, 'package_price' => 10, 'status' => 'active']);
        $this->actingAsApi($this->user)->getJson('/api/me/subscriptions')->assertOk()->assertJsonPath('data.0.remaining_competitions', null)->assertJsonPath('data.0.number_of_used_competitions', null)
            ->assertJsonPath('data.0.allow_multiple_scoreboard_devices', false);
        $this->actingAsApi($this->admin)->postJson("/api/admin/package-requests/$requestId/approve", ['subscription_package_id' => $this->package->id])->assertUnprocessable();
        $this->assertSame('active', $legacy->fresh()->status);
        $this->assertDatabaseHas('package_requests', ['id' => $requestId, 'status' => 'pending']);
    }

    public function test_legacy_effective_subscription_does_not_block_competition_creation(): void
    {
        $organizer = Organizer::create(['user_id' => $this->user->id, 'country_id' => $this->country->id, 'name' => 'Legacy', 'email' => $this->user->email, 'phone' => '123', 'logo' => 'logo.png', 'established_at' => 2020]);
        $this->user->forceFill(['is_organizer' => true, 'organizer_profile_complete' => true, 'timezone' => 'Africa/Cairo'])->save();
        $venue = $organizer->venues()->create(['country_id' => $this->country->id, 'name' => 'Venue', 'city' => 'Cairo', 'address' => 'Street', 'table_count' => 4]);
        $legacy = Subscription::create(['user_id' => $this->user->id, 'organizer_id' => $organizer->id, 'subscription_package_id' => $this->package->id, 'package_price' => 10, 'status' => 'active']);
        $payload = ['type' => 'tournament', 'status' => 'draft', 'name' => 'Legacy', 'description' => 'Test', 'country_id' => $this->country->id, 'city' => 'Cairo', 'game_type' => 'Pool', 'discipline' => '9-Ball', 'ruleset' => 'World Pool Rules', 'format' => 'single_elimination', 'win_condition_type' => 'race_to', 'race_to' => 5, 'handicap' => false, 'division' => 'Open', 'break_format' => 'Alternate Break', 'max_players' => 32, 'entry_fee' => 0, 'prize_pool' => 0, 'currency' => 'GBP', 'prize_notes' => 'None', 'primary_venue_id' => $venue->id, 'venues' => [$venue->id], 'cover' => UploadedFile::fake()->image('cover.png')];
        $id = $this->actingAsApi($this->user)->postJson('/api/competitions', $payload)->assertCreated()->json('data.id');
        $this->assertDatabaseHas('competitions', ['id' => $id, 'subscription_id' => $legacy->id]);
        $this->assertNull($legacy->fresh()->number_of_used_competitions);
    }

    public function test_assignment_schedules_notification_and_audits_after_success(): void
    {
        $notifications = \Mockery::mock(\App\Services\Notifications\DatabaseNotificationService::class);
        $notifications->shouldReceive('dispatchSimple')->once()->withArgs(fn ($recipients, $event, ...$rest) => $event === 'subscription.assigned' && $recipients[0]->id === $this->user->id);
        $this->app->instance(\App\Services\Notifications\DatabaseNotificationService::class, $notifications);
        $id = $this->actingAsApi($this->admin)->postJson('/api/admin/users/'.$this->user->id.'/assign-package', ['subscription_package_id' => $this->package->id])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('admin_audits', ['actor_user_id' => $this->admin->id, 'action' => 'subscription.assigned', 'target_id' => $id]);
    }

    public function test_quota_attribution_retry_update_and_replacement(): void
    {
        $organizer = Organizer::create(['user_id' => $this->user->id, 'country_id' => $this->country->id, 'name' => 'Organizer', 'email' => $this->user->email, 'phone' => '123', 'logo' => 'logo.png', 'established_at' => 2020]);
        $this->user->forceFill(['is_organizer' => true, 'organizer_profile_complete' => true, 'timezone' => 'Africa/Cairo'])->save();
        $venue = $organizer->venues()->create(['country_id' => $this->country->id, 'name' => 'Venue', 'city' => 'Cairo', 'address' => 'Street', 'table_count' => 4]);
        $this->actingAsApi($this->admin)->postJson('/api/admin/users/'.$this->user->id.'/assign-package', ['subscription_package_id' => $this->package->id])->assertCreated();
        $firstSubscription = $this->user->subscriptions()->first();
        $payload = ['type' => 'tournament', 'status' => 'draft', 'name' => 'Tournament', 'description' => 'Test', 'country_id' => $this->country->id, 'city' => 'Cairo', 'game_type' => 'Pool', 'discipline' => '9-Ball', 'ruleset' => 'World Pool Rules', 'format' => 'single_elimination', 'win_condition_type' => 'race_to', 'race_to' => 5, 'handicap' => false, 'division' => 'Open', 'break_format' => 'Alternate Break', 'max_players' => 16, 'entry_fee' => 0, 'prize_pool' => 0, 'currency' => 'GBP', 'prize_notes' => 'None', 'primary_venue_id' => $venue->id, 'venues' => [$venue->id], 'cover' => UploadedFile::fake()->image('cover.png')];
        $this->actingAsApi($this->user);
        $this->postJson('/api/competitions', array_merge($payload, ['max_players' => 32]))->assertUnprocessable();
        // This mismatch passes request validation but fails after the competition row is inserted.
        $this->postJson('/api/competitions', array_merge($payload, ['game_type' => 'Snooker']))->assertUnprocessable();
        $this->assertDatabaseCount('competitions', 0);
        $this->assertSame(0, $firstSubscription->fresh()->number_of_used_competitions);
        $one = $this->withHeader('Idempotency-Key', 'one')->postJson('/api/competitions', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/competitions', $payload)->assertCreated()->assertJsonPath('data.id', $one);
        $this->assertSame(1, $firstSubscription->fresh()->number_of_used_competitions);
        $this->withHeader('Idempotency-Key', 'two')->postJson('/api/competitions', array_merge($payload, ['type' => 'league', 'rounds' => 4, 'points_system' => ['win' => 3, 'draw' => 1, 'loss' => 0], 'season_name' => 'Season', 'match_days' => ['Tue'], 'match_frequency' => 'Weekly', 'break_weeks' => 0, 'format' => 'round_robin']))->assertCreated();
        $this->assertSame(2, $firstSubscription->fresh()->number_of_used_competitions);
        $this->withHeader('Idempotency-Key', 'three')->postJson('/api/competitions', $payload)->assertUnprocessable();
        $this->patchJson('/api/competitions/'.$one, ['max_players' => 32])->assertUnprocessable();
        $this->patchJson('/api/competitions/'.$one, ['name' => 'Updated'])->assertOk();
        $this->assertSame(2, $firstSubscription->fresh()->number_of_used_competitions);
        $this->actingAsApi($this->admin)->postJson('/api/admin/users/'.$this->user->id.'/assign-package', ['subscription_package_id' => $this->package->id, 'replace_existing' => true])->assertCreated();
        $secondSubscription = $this->user->subscriptions()->latest('id')->first();
        $this->assertDatabaseHas('competitions', ['id' => $one, 'subscription_id' => $firstSubscription->id]);
        $this->assertSame(0, $secondSubscription->number_of_used_competitions);
        $this->actingAsApi($this->user)->deleteJson('/api/competitions/'.$one)->assertOk();
        $this->withHeader('Idempotency-Key', 'one')->postJson('/api/competitions', $payload)->assertUnprocessable();
        $this->assertSame(2, $firstSubscription->fresh()->number_of_used_competitions);
    }
}
