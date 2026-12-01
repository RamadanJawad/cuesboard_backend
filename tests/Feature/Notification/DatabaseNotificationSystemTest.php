<?php

namespace Tests\Feature\Notification;

use App\Jobs\PersistDatabaseNotificationJob;
use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Regions\Country;
use App\Models\User;
use App\Notifications\DatabaseEventNotification;
use App\Services\Matches\CompetitionMatchGenerationService;
use App\Services\Notifications\DatabaseNotificationService;
use App\Services\Registration\CompetitionRegistrationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseNotificationSystemTest extends TestCase
{
    // RefreshDatabase normally keeps the whole test in a transaction. These
    // tests need real commit/rollback callbacks, so the migrated SQLite DB is
    // used without the outer test transaction.
    public function beginDatabaseTransaction(): void {}

    protected function setUp(): void
    {
        parent::setUp();
        $this->cleanDatabase();
    }

    protected function tearDown(): void
    {
        $this->cleanDatabase();
        parent::tearDown();
    }

    private function cleanDatabase(): void
    {
        DB::statement('PRAGMA foreign_keys=OFF');
        foreach (Schema::getTableListing() as $table) {
            if ($table !== 'migrations') {
                DB::table($table)->delete();
            }
        }
        DB::statement('PRAGMA foreign_keys=ON');
    }

    public function test_jobs_are_dispatched_after_commit_and_rows_are_not_written_by_the_request(): void
    {
        Queue::fake();
        $recipient = User::factory()->create();

        DB::transaction(function () use ($recipient): void {
            app(DatabaseNotificationService::class)->dispatchSimple(
                [$recipient], 'competition.league.started', 'League Started', 'Your league has officially started.',
                'بدأ الدوري', 'بدأ الدوري الخاص بك رسميًا.', 'competition', 123, 'league:123:started',
            );

            Queue::assertNothingPushed();
            $this->assertDatabaseCount('notifications', 0);
        });

        Queue::assertPushed(PersistDatabaseNotificationJob::class, function (PersistDatabaseNotificationJob $job) use ($recipient): bool {
            return $job->recipientUserIds === [$recipient->id]
                && $job->connection === 'database'
                && $job->event === 'competition.league.started';
        });
        $this->assertDatabaseCount('notifications', 0);
        $this->assertFalse(is_subclass_of(DatabaseEventNotification::class, ShouldQueue::class));
    }

    public function test_rolled_back_business_transaction_does_not_enqueue_a_notification_job(): void
    {
        Queue::fake();
        $recipient = User::factory()->create();

        try {
            DB::transaction(function () use ($recipient): void {
                app(DatabaseNotificationService::class)->dispatchSimple(
                    [$recipient], 'competition.join_request.received', 'New Join Request', 'A Player requested to join.',
                    'طلب انضمام جديد', 'طلب لاعب الانضمام.', 'registration', 17, 'registration:17:pending',
                );

                throw new \RuntimeException('force rollback');
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame('force rollback', $exception->getMessage());
        }

        Queue::assertNothingPushed();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_worker_persists_nested_bilingual_json_and_retries_are_idempotent(): void
    {
        $recipient = User::factory()->create();
        $job = new PersistDatabaseNotificationJob(
            [$recipient->id, $recipient->id],
            'competition.league.started',
            ['title' => 'League Started', 'body' => 'Your league has officially started.'],
            ['title' => 'بدأ الدوري', 'body' => 'بدأ الدوري الخاص بك رسميًا.'],
            'competition',
            123,
            'league:123:started',
        );

        $job->handle();
        $firstId = $recipient->notifications()->value('id');
        $job->handle();

        $this->assertDatabaseCount('notifications', 1);
        $notification = $recipient->notifications()->firstOrFail();
        $this->assertSame($firstId, $notification->id);
        $this->assertSame('competition.league.started', $notification->type);
        $this->assertSame([
            'event' => 'competition.league.started',
            'en' => ['title' => 'League Started', 'body' => 'Your league has officially started.'],
            'ar' => ['title' => 'بدأ الدوري', 'body' => 'بدأ الدوري الخاص بك رسميًا.'],
            'action_type' => 'competition',
            'action_id' => 123,
        ], $notification->data);
        $this->assertArrayNotHasKey('image', $notification->data);
    }

    public function test_multi_recipient_jobs_are_chunked_and_deliver_once_per_unique_recipient(): void
    {
        $recipients = User::factory()->count(205)->create();
        $job = new PersistDatabaseNotificationJob(
            [...$recipients->modelKeys(), $recipients->first()->id],
            'competition.league.started',
            ['title' => 'League Started', 'body' => 'The league has started.'],
            ['title' => 'بدأ الدوري', 'body' => 'بدأ الدوري.'],
            'competition',
            777,
            'league:777:started',
        );

        $job->handle();
        $job->handle();

        $this->assertDatabaseCount('notifications', 205);
        $this->assertSame(205, DB::table('notifications')->distinct()->count('notifiable_id'));
    }

    public function test_notification_api_localizes_listing_and_supports_read_actions_with_recipient_isolation(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        (new PersistDatabaseNotificationJob(
            [$owner->id], 'competition.league.started',
            ['title' => 'League Started', 'body' => 'The league has started.'],
            ['title' => 'بدأ الدوري', 'body' => 'بدأ الدوري الخاص بك رسميًا.'],
            'competition', 123, 'league:123:started',
        ))->handle();
        $id = $owner->notifications()->value('id');

        $this->getJson('/api/me/notifications')->assertUnauthorized();

        $this->actingAsApi($owner)
            ->getJson('/api/me/notifications', ['Accept-Language' => 'ar-EG'])
            ->assertOk()
            ->assertJsonPath('data.data.0.type', 'competition.league.started')
            ->assertJsonPath('data.data.0.title', 'بدأ الدوري')
            ->assertJsonPath('data.data.0.body', 'بدأ الدوري الخاص بك رسميًا.')
            ->assertJsonPath('data.data.0.action_type', 'competition')
            ->assertJsonPath('data.data.0.action_id', 123);

        $this->actingAsApi($owner)
            ->getJson('/api/me/notifications', ['Accept-Language' => 'fr-FR'])
            ->assertOk()
            ->assertJsonPath('data.data.0.title', 'League Started');
        $this->actingAsApi($owner)
            ->getJson('/api/me/notifications', ['Accept-Language' => 'en-US'])
            ->assertOk()
            ->assertJsonPath('data.data.0.title', 'League Started');

        $this->assertSame('بدأ الدوري الخاص بك رسميًا.', $owner->notifications()->findOrFail($id)->data['ar']['body']);
        $this->actingAsApi($owner)->getJson('/api/me/notifications/unread-count')
            ->assertOk()->assertJsonPath('data.count', 1);
        $this->actingAsApi($other)->getJson('/api/me/notifications')
            ->assertOk()->assertJsonPath('data.total', 0);
        $this->actingAsApi($other)->patchJson('/api/me/notifications/'.$id.'/read')->assertNotFound();

        $this->actingAsApi($owner)->patchJson('/api/me/notifications/'.$id.'/read')->assertOk()
            ->assertJsonPath('data.read_at', fn ($value) => is_string($value));
        $this->actingAsApi($owner)->patchJson('/api/me/notifications/'.$id.'/read')->assertOk();
        $this->actingAsApi($owner)->getJson('/api/me/notifications/unread-count')
            ->assertOk()->assertJsonPath('data.count', 0);

        (new PersistDatabaseNotificationJob(
            [$owner->id], 'match.scheduled', ['title' => 'Match Scheduled', 'body' => 'Match time is set.'],
            ['title' => 'تم تحديد موعد المباراة', 'body' => 'تم تحديد الموعد.'], 'match', 456, 'match:456:scheduled',
        ))->handle();
        $this->actingAsApi($owner)->patchJson('/api/me/notifications/read-all')->assertOk()->assertJsonPath('data.updated', 1);

        for ($index = 0; $index < 16; $index++) {
            (new PersistDatabaseNotificationJob(
                [$owner->id], 'match.scheduled', ['title' => 'Match Scheduled', 'body' => 'A match was scheduled.'],
                ['title' => 'تم تحديد موعد المباراة', 'body' => 'تم تحديد موعد المباراة.'], 'match', $index + 1, 'match:page:'.$index,
            ))->handle();
        }
        $this->actingAsApi($owner)->getJson('/api/me/notifications')
            ->assertOk()->assertJsonPath('data.per_page', 15)->assertJsonPath('data.count', 15)->assertJsonPath('data.total', 18);
        $this->actingAsApi($owner)->getJson('/api/me/notifications?unread=true&per_page=50')
            ->assertOk()->assertJsonPath('data.count', 16)->assertJsonPath('data.total', 16);
        $this->actingAsApi($owner)->getJson('/api/me/notifications?per_page=51')->assertUnprocessable();
    }

    public function test_inactive_accounts_are_blocked_from_the_notification_api(): void
    {
        $inactive = User::factory()->create(['status' => 'BLOCKED']);

        $this->actingAsApi($inactive)
            ->getJson('/api/me/notifications')
            ->assertForbidden();
    }

    public function test_pending_join_request_and_approval_use_after_commit_jobs(): void
    {
        Queue::fake();
        [$owner, $competition] = $this->makeLeague();
        $player = User::factory()->create(['name' => 'Ahmed']);
        $player->player()->create(['full_name' => 'Ahmed Player']);

        $registration = app(CompetitionRegistrationService::class)->joinCompetition($player, $competition->id);
        Queue::assertPushed(PersistDatabaseNotificationJob::class, fn ($job) =>
            $job->event === 'competition.join_request.received'
            && $job->recipientUserIds === [$owner->id]
            && $job->actionType === 'registration'
            && (int) $job->actionId === (int) $registration->id
        );
        $this->assertDatabaseCount('notifications', 0);

        app(CompetitionRegistrationService::class)->approveRegistration($owner, $registration->id);
        Queue::assertPushedTimes(PersistDatabaseNotificationJob::class, 2);
        Queue::assertPushed(PersistDatabaseNotificationJob::class, fn ($job) =>
            $job->event === 'competition.registration.approved'
            && $job->recipientUserIds === [$player->id]
        );
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_invited_registration_emits_one_acceptance_event_instead_of_a_join_request(): void
    {
        Queue::fake();
        [$owner, $competition] = $this->makeLeague('Invite Acceptance League', 'invite_only');
        $player = User::factory()->create(['name' => 'Mona']);
        $player->player()->create(['full_name' => 'Mona Player']);
        $competition->invitations()->create(['user_id' => $player->id]);

        app(CompetitionRegistrationService::class)->joinCompetition($player, $competition->id);

        Queue::assertPushedTimes(PersistDatabaseNotificationJob::class, 1);
        Queue::assertPushed(PersistDatabaseNotificationJob::class, fn ($job) =>
            $job->event === 'competition.invitation.accepted'
            && $job->recipientUserIds === [$owner->id]
        );
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_payment_link_ready_is_queued_without_putting_the_payment_url_in_notification_data(): void
    {
        Queue::fake();
        [$owner, $competition] = $this->makeLeague('Paid Notification League');
        $competition->forceFill(['entry_fee' => '50.00', 'currency' => 'USD'])->save();
        $player = User::factory()->create();
        $player->player()->create(['full_name' => 'Paid Player']);
        $registration = app(CompetitionRegistrationService::class)->joinCompetition($player, $competition->id);

        app(CompetitionRegistrationService::class)->preparePaymentLink(
            $owner,
            $registration->id,
            'https://payments.example.test/secret-link',
        );

        Queue::assertPushedTimes(PersistDatabaseNotificationJob::class, 2);
        Queue::assertPushed(PersistDatabaseNotificationJob::class, fn ($job) =>
            $job->event === 'competition.payment_link.ready'
            && $job->recipientUserIds === [$player->id]
            && ! str_contains(json_encode($job->en), 'secret-link')
            && ! str_contains(json_encode($job->ar), 'secret-link')
        );
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_league_start_notifies_only_the_finalized_eligible_active_roster(): void
    {
        Queue::fake();
        [$owner, $competition] = $this->makeLeague('Finalized League');
        $eligible = [];
        foreach (['Player One', 'Player Two'] as $name) {
            $player = User::factory()->create();
            $profile = $player->player()->create(['full_name' => $name]);
            $eligible[] = $player->id;
            $competition->registrations()->create([
                'user_id' => $player->id, 'status' => 'approved', 'entry_fee_amount' => '0.00', 'currency' => null,
            ]);
        }

        $pending = User::factory()->create();
        $pending->player()->create(['full_name' => 'Pending Player']);
        $competition->registrations()->create([
            'user_id' => $pending->id, 'status' => 'pending', 'entry_fee_amount' => '0.00', 'currency' => null,
        ]);
        $blocked = User::factory()->create();
        $blockedProfile = $blocked->player()->create(['full_name' => 'Blocked Player']);
        $blockedProfile->forceFill(['admin_blocked' => true])->save();
        $competition->registrations()->create([
            'user_id' => $blocked->id, 'status' => 'approved', 'entry_fee_amount' => '0.00', 'currency' => null,
        ]);

        app(CompetitionMatchGenerationService::class)->generate($owner, [
            'competition_id' => $competition->id,
            'schedule_matches' => false,
        ]);

        Queue::assertPushedTimes(PersistDatabaseNotificationJob::class, 1);
        $job = Queue::pushed(PersistDatabaseNotificationJob::class)->first();
        $this->assertSame('competition.league.started', $job->event);
        $this->assertEqualsCanonicalizing($eligible, $job->recipientUserIds);
        $this->assertSame('in_progress', $competition->fresh()->process_status);
        $this->assertDatabaseCount('notifications', 0);

        $job->handle();
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(2, DB::table('notifications')->where('type', 'competition.league.started')->count());
    }

    /** @return array{User,Competition} */
    private function makeLeague(string $name = 'Notification League', string $registrationType = 'open'): array
    {
        $country = Country::query()->create([
            'name' => $name.' Country',
            'iso2' => strtoupper(fake()->unique()->lexify('??')),
            'iso3' => strtoupper(fake()->unique()->lexify('???')),
            'is_active' => true,
        ]);
        $owner = User::factory()->create(['is_organizer' => true]);
        Organizer::query()->create([
            'user_id' => $owner->id,
            'country_id' => $country->id,
            'name' => $name.' Organizer',
            'email' => $owner->email,
            'phone' => '+10000000000',
            'logo' => 'organizers/test-logo.png',
            'established_at' => 2020,
        ]);
        $competition = Competition::query()->create([
            'organizer_id' => $owner->organizer()->value('id'),
            'type' => 'league',
            'name' => $name,
            'status' => 'published',
            'visibility' => 'public',
            'process_status' => 'waiting_registration',
            'format' => 'round_robin',
            'win_condition_type' => 'race_to',
            'race_to' => 5,
            'rounds' => 1,
            'registration_type' => $registrationType,
            'approval_required' => true,
            'entry_fee' => '0.00',
            'max_players' => 10,
            'timezone' => 'UTC',
        ]);

        return [$owner, $competition];
    }
}
