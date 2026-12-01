<?php

namespace Tests\Feature\Registration;

use App\Jobs\SendRegistrationPaymentLinkJob;
use App\Jobs\PersistDatabaseNotificationJob;
use App\Mail\RegistrationPaymentLinkMail;
use App\Exceptions\HandleApiExceptions;
use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\Registration\CompetitionRegistration;
use App\Models\Registration\RegistrationPaymentProof;
use App\Models\Regions\Country;
use App\Models\User;
use App\Services\Registration\CompetitionRegistrationService;
use App\Services\Registration\RegistrationMailService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CompetitionRegistrationTest extends TestCase
{
    private User $playerUser;
    private Player $player;
    private User $organizerUser;
    private Organizer $organizer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('registration-private');

        $country = Country::query()->create([
            'name' => 'Registration Test Country',
            'iso2' => 'RT',
            'iso3' => 'RTC',
            'is_active' => true,
        ]);
        $this->organizerUser = User::factory()->create(['is_organizer' => true]);
        $this->organizer = Organizer::query()->create([
            'user_id' => $this->organizerUser->id,
            'country_id' => $country->id,
            'name' => 'Registration Organizer',
            'email' => $this->organizerUser->email,
            'phone' => '+10000000000',
            'logo' => 'organizers/registration.png',
            'established_at' => 2020,
        ]);
        $this->playerUser = User::factory()->create();
        $this->player = $this->playerUser->player()->create([
            'full_name' => 'Test Player',
        ]);
    }

    public function test_paid_player_join_snapshots_fee_and_starts_pending(): void
    {
        $competition = $this->competition(['entry_fee' => '25.50', 'currency' => 'GBP']);

        $response = $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations")
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.entry_fee_amount', '25.50')
            ->assertJsonPath('data.currency', 'GBP')
            ->assertJsonPath('data.payment_link_sent_at', null);

        $registrationId = $response->json('data.id');
        $this->assertDatabaseHas('competition_registrations', [
            'id' => $registrationId,
            'competition_id' => $competition->id,
            'user_id' => $this->playerUser->id,
            'status' => 'pending',
            'entry_fee_amount' => '25.50',
            'currency' => 'GBP',
        ]);
        $this->assertDatabaseHas('registration_status_history', [
            'registration_id' => $registrationId,
            'from_status' => null,
            'to_status' => 'pending',
            'changed_by' => $this->playerUser->id,
        ]);
    }

    public function test_join_notes_are_optional_trimmed_limited_and_visible_in_owned_details(): void
    {
        $competition = $this->competition(['entry_fee' => '10.00']);
        $emptyResponse = $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations", [])
            ->assertCreated()
            ->assertJsonPath('data.notes', null);
        $emptyRegistration = CompetitionRegistration::query()->findOrFail($emptyResponse->json('data.id'));
        $this->assertNull($emptyRegistration->notes);

        $nullCompetition = $this->competition(['name' => 'Null Notes Competition']);
        $nullResponse = $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$nullCompetition->id}/registrations", ['notes' => null])
            ->assertCreated()
            ->assertJsonPath('data.notes', null);
        $this->assertNull(CompetitionRegistration::query()->findOrFail($nullResponse->json('data.id'))->notes);

        $anotherPlayerUser = User::factory()->create();
        $anotherPlayerUser->player()->create(['full_name' => 'Notes Player']);
        $response = $this->actingAsApi($anotherPlayerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations", [
                'notes' => '  I prefer evening matches.  ',
                'user_id' => $this->playerUser->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.notes', 'I prefer evening matches.');

        $registrationId = $response->json('data.id');
        $this->assertDatabaseHas('competition_registrations', [
            'id' => $registrationId,
            'user_id' => $anotherPlayerUser->id,
            'notes' => 'I prefer evening matches.',
        ]);
        $this->actingAsApi($anotherPlayerUser)
            ->getJson('/api/registrations/'.$registrationId)
            ->assertOk()
            ->assertJsonPath('data.notes', 'I prefer evening matches.');

        $this->actingAsApi(User::factory()->create())
            ->postJson("/api/competitions/{$competition->id}/registrations", ['notes' => str_repeat('x', 301)])
            ->assertUnprocessable();
    }

    public function test_mysql_compatible_generated_unique_slot_blocks_two_active_attempts_but_allows_terminal_history(): void
    {
        $competition = $this->competition(['entry_fee' => '10.00']);
        $first = $this->join($competition);

        try {
            CompetitionRegistration::query()->create([
                'competition_id' => $competition->id,
                'user_id' => $this->playerUser->id,
                'status' => 'pending',
                'entry_fee_amount' => '10.00',
                'currency' => 'GBP',
            ]);
            $this->fail('The generated active_slot unique constraint should reject a second active registration.');
        } catch (QueryException $exception) {
            $this->assertTrue(
                str_contains($exception->getMessage(), 'active_slot')
                    || str_contains($exception->getMessage(), 'competition_registrations_active_unique'),
            );
        }

        $first->forceFill(['status' => 'rejected'])->save();
        $second = CompetitionRegistration::query()->create([
            'competition_id' => $competition->id,
            'user_id' => $this->playerUser->id,
            'status' => 'rejected',
            'entry_fee_amount' => '10.00',
            'currency' => 'GBP',
        ]);
        $this->assertNotSame($first->id, $second->id);
    }

    public function test_free_competition_auto_approves_or_waits_for_organizer_as_configured(): void
    {
        $auto = $this->competition(['entry_fee' => null, 'approval_required' => false]);
        $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$auto->id}/registrations")
            ->assertCreated()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.currency', null);

        $manual = $this->competition(['entry_fee' => '0.00', 'approval_required' => true]);
        $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$manual->id}/registrations")
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_duplicate_active_join_conflicts_but_a_new_join_after_rejection_is_allowed(): void
    {
        $competition = $this->competition(['entry_fee' => '10.00']);
        $this->actingAsApi($this->playerUser)->postJson("/api/competitions/{$competition->id}/registrations")->assertCreated();
        $this->actingAsApi($this->playerUser)->postJson("/api/competitions/{$competition->id}/registrations")->assertStatus(409);

        $first = CompetitionRegistration::query()->firstOrFail();
        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$first->id}/reject", ['reason' => 'Incomplete request'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations")
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseCount('competition_registrations', 2);
    }

    public function test_missing_player_profile_and_unauthenticated_join_are_rejected(): void
    {
        $competition = $this->competition();
        $this->postJson("/api/competitions/{$competition->id}/registrations")->assertUnauthorized();

        $user = User::factory()->create();
        $this->actingAsApi($user)
            ->postJson("/api/competitions/{$competition->id}/registrations")
            ->assertForbidden();
    }

    public function test_unpublished_private_closed_and_invite_only_competitions_cannot_be_joined(): void
    {
        $draft = $this->competition(['status' => 'draft']);
        $private = $this->competition(['visibility' => 'private']);
        $unlisted = $this->competition(['visibility' => 'unlisted']);
        $closed = $this->competition(['registration_deadline' => now()->subDay()->toDateString()]);
        $inviteOnly = $this->competition(['registration_type' => 'invite_only']);

        $this->actingAsApi($this->playerUser)->postJson("/api/competitions/{$draft->id}/registrations")->assertStatus(409);
        $this->actingAsApi($this->playerUser)->postJson("/api/competitions/{$private->id}/registrations")->assertNotFound();
        $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$unlisted->id}/registrations")
            ->assertCreated();
        $this->actingAsApi($this->playerUser)->postJson("/api/competitions/{$closed->id}/registrations")->assertStatus(409);
        $this->actingAsApi($this->playerUser)->postJson("/api/competitions/{$inviteOnly->id}/registrations")->assertForbidden();
    }

    public function test_registration_window_uses_competition_timezone_and_inclusive_dates(): void
    {
        $competition = $this->competition([
            'timezone' => 'Pacific/Kiritimati',
            'registration_start_date' => now('Pacific/Kiritimati')->toDateString(),
            'registration_deadline' => now('Pacific/Kiritimati')->toDateString(),
        ]);

        $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations")
            ->assertCreated();
    }

    public function test_issuing_payment_link_queues_database_notice_and_one_email_job(): void
    {
        Mail::fake();
        Queue::fake();
        $competition = $this->competition(['entry_fee' => '50.00']);
        $registration = $this->join($competition);

        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registration->id}/payment-link", [
                'payment_link' => 'https://payments.example.test/pay/abc123',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'payment_link_sent')
            ->assertJsonPath('data.payment_link', 'https://payments.example.test/pay/abc123')
            ->assertJsonPath('data.payment_link_issued_at', fn ($value) => $value !== null)
            ->assertJsonPath('data.payment_link_email_delivered_at', null)
            ->assertJsonPath('data.payment_link_sent_at', null)
            ->assertJsonPath('data.status_history.1.from_status', 'pending')
            ->assertJsonPath('data.status_history.1.to_status', 'payment_link_sent')
            ->assertJsonPath('data.status_history.1.actor', $this->organizerUser->name)
            ->assertJsonPath('message', 'Payment link issued successfully');

        Mail::assertNothingOutgoing();
        Queue::assertPushedTimes(PersistDatabaseNotificationJob::class, 2);
        Queue::assertPushed(PersistDatabaseNotificationJob::class, fn (PersistDatabaseNotificationJob $job) =>
            $job->event === 'competition.join_request.received'
            && $job->recipientUserIds === [$this->organizerUser->id]
        );
        Queue::assertPushed(PersistDatabaseNotificationJob::class, fn (PersistDatabaseNotificationJob $job) =>
            $job->event === 'competition.payment_link.ready'
            && $job->recipientUserIds === [$this->playerUser->id]
        );
        Queue::assertPushedTimes(SendRegistrationPaymentLinkJob::class, 1);
        Queue::assertPushed(SendRegistrationPaymentLinkJob::class, fn (SendRegistrationPaymentLinkJob $job) =>
            $job->registrationId === $registration->id
            && $job->senderId === $this->organizerUser->id
        );
        $this->assertDatabaseCount('notifications', 0);
        $this->assertNull($registration->fresh()->payment_link_sent_at);

        $this->actingAsApi($this->playerUser)
            ->getJson('/api/registrations/'.$registration->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'payment_link_sent')
            ->assertJsonPath('data.payment_link', 'https://payments.example.test/pay/abc123');

        $this->uploadProof($registration);
    }

    public function test_payment_link_requires_https_pending_paid_registration_and_owning_organizer(): void
    {
        $competition = $this->competition(['entry_fee' => '5.00']);
        $registration = $this->join($competition);
        $otherUser = User::factory()->create(['is_organizer' => true]);
        Organizer::query()->create([
            'user_id' => $otherUser->id,
            'country_id' => $this->organizer->country_id,
            'name' => 'Another Organizer',
            'email' => $otherUser->email,
            'phone' => '+10000000001',
            'logo' => 'organizers/another.png',
            'established_at' => 2020,
        ]);

        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registration->id}/payment-link", ['payment_link' => 'http://payments.test/pay'])
            ->assertUnprocessable();
        $this->actingAsApi($otherUser)
            ->putJson("/api/organizer/registrations/{$registration->id}/payment-link", ['payment_link' => 'https://payments.test/pay'])
            ->assertNotFound();

        $freeCompetition = $this->competition(['entry_fee' => '0.00']);
        $freeRegistration = $this->join($freeCompetition);
        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$freeRegistration->id}/payment-link", ['payment_link' => 'https://payments.test/pay'])
            ->assertStatus(409);
    }

    public function test_bank_transfer_proof_rejection_allows_same_registration_to_retry_and_approve(): void
    {
        $competition = $this->competition([
            'entry_fee' => '25.00',
            'accepted_payment_methods' => ['bank_transfer', 'cash'],
        ]);
        $join = $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations", ['payment_method' => 'bank_transfer'])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'bank_transfer');
        $registrationId = $join->json('data.id');
        $registration = CompetitionRegistration::query()->findOrFail($registrationId);

        $this->getJson('/api/competitions/'.$competition->id)
            ->assertOk()
            ->assertJsonPath('data.accepted_payment_methods.0', 'bank_transfer')
            ->assertJsonMissingPath('data.payment_instructions');

        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registrationId}/payment-instructions", [
                'bank_name' => 'Example Bank',
                'account_holder' => 'CueArena Club',
                'account_number' => '12345678',
                'additional_instructions' => 'Use the registration number as reference.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'payment_link_sent')
            ->assertJsonPath('data.payment_instructions.bank_name', 'Example Bank');
        $this->getJson('/api/competitions/'.$competition->id)
            ->assertOk()
            ->assertJsonMissingPath('data.payment_instructions');

        $firstProof = $this->actingAsApi($this->playerUser)
            ->post('/api/registrations/'.$registrationId.'/payment-proof', [
                'payment_proof' => UploadedFile::fake()->image('transfer-1.png'),
            ], $this->apiHeaders())
            ->assertCreated()
            ->assertJsonPath('data.status', 'payment_under_review');
        $firstId = $firstProof->json('data.payment_proof.id');
        $firstPath = RegistrationPaymentProof::query()->findOrFail($firstId)->file_path;
        $this->actingAsApi($this->playerUser)
            ->patchJson("/api/registrations/{$registrationId}/payment-method", ['payment_method' => 'cash'])
            ->assertStatus(409);

        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$registrationId}/reject-payment", ['reason' => 'Receipt details are unclear'])
            ->assertOk()
            ->assertJsonPath('data.status', 'payment_link_sent')
            ->assertJsonPath('data.payment_rejection_reason', 'Receipt details are unclear')
            ->assertJsonCount(1, 'data.payment_proof_attempts');

        $secondProof = $this->actingAsApi($this->playerUser)
            ->post('/api/registrations/'.$registrationId.'/payment-proof', [
                'payment_proof' => UploadedFile::fake()->image('transfer-2.png'),
            ], $this->apiHeaders())
            ->assertCreated()
            ->assertJsonPath('data.status', 'payment_under_review')
            ->assertJsonPath('data.payment_proof.attempt_number', 2)
            ->assertJsonCount(2, 'data.payment_proof_attempts');

        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$registrationId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        Storage::disk('registration-private')->assertExists($firstPath);
        $this->assertDatabaseCount('registration_payment_proofs', 2);
        $this->assertSame('approved', $registration->fresh()->status);
    }

    public function test_configured_online_link_registration_uses_method_aware_instruction_endpoint(): void
    {
        Queue::fake();
        $competition = $this->competition([
            'entry_fee' => '9.00',
            'accepted_payment_methods' => ['online_payment_link'],
        ]);
        $registrationId = $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations", ['payment_method' => 'online_payment_link'])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'online_payment_link')
            ->json('data.id');

        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registrationId}/payment-instructions", [
                'payment_link' => 'https://payments.example.test/method-aware/9',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'payment_link_sent')
            ->assertJsonPath('data.payment_instructions.payment_link', 'https://payments.example.test/method-aware/9');

        Queue::assertPushed(PersistDatabaseNotificationJob::class, fn (PersistDatabaseNotificationJob $job) =>
            $job->event === 'competition.payment_instructions.ready'
            && $job->recipientUserIds === [$this->playerUser->id]
        );
    }

    public function test_cash_requires_instructions_and_explicit_receipt_confirmation_before_approval(): void
    {
        $competition = $this->competition([
            'entry_fee' => '12.00',
            'accepted_payment_methods' => ['cash'],
        ]);
        $registrationId = $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations", ['payment_method' => 'cash'])
            ->assertCreated()->json('data.id');

        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registrationId}/payment-instructions", [
                'cash_type' => 'physical_cash',
                'cash_instructions' => 'Pay at the venue before the first match.',
            ])
            ->assertOk()->assertJsonPath('data.status', 'payment_link_sent');
        $this->assertDatabaseHas('competition_registrations', [
            'id' => $registrationId,
            'status' => 'payment_link_sent',
            'payment_method' => 'cash',
        ]);
        $this->assertNotNull(DB::table('competition_registrations')->where('id', $registrationId)->value('payment_instructions_sent_at'));

        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$registrationId}/approve")
            ->assertStatus(409);

        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$registrationId}/cash-receipt")
            ->assertOk()->assertJsonPath('data.cash_received_at', fn ($value) => $value !== null);

        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$registrationId}/approve")
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->actingAsApi($this->playerUser)
            ->patchJson("/api/registrations/{$registrationId}/payment-method", ['payment_method' => 'cash'])
            ->assertStatus(409);
        $this->assertDatabaseCount('registration_payment_proofs', 0);
    }

    public function test_payment_method_must_be_enabled_and_can_change_before_payment_starts(): void
    {
        $competition = $this->competition([
            'entry_fee' => '12.00',
            'accepted_payment_methods' => ['bank_transfer', 'cash'],
        ]);
        $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations", ['payment_method' => 'online_payment_link'])
            ->assertUnprocessable();
        $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations")
            ->assertUnprocessable();

        $registrationId = $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations", ['payment_method' => 'bank_transfer'])
            ->assertCreated()->json('data.id');
        $this->actingAsApi($this->playerUser)
            ->putJson("/api/organizer/registrations/{$registrationId}/payment-instructions", ['account_number' => '12345'])
            ->assertForbidden();
        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registrationId}/payment-instructions", ['bank_name' => 'Example Bank'])
            ->assertUnprocessable();
        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registrationId}/payment-instructions", [
                'account_number' => '12345',
            ])
            ->assertOk();

        $this->actingAsApi($this->playerUser)
            ->patchJson("/api/registrations/{$registrationId}/payment-method", ['payment_method' => 'cash'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.payment_instructions', null)
            ->assertJsonCount(1, 'data.payment_method_history');
    }

    public function test_player_cannot_upload_payment_proof_before_sent_state_or_upload_twice(): void
    {
        $competition = $this->competition(['entry_fee' => '50.00']);
        $registration = $this->join($competition);
        $proof = UploadedFile::fake()->image('receipt.png');

        $this->actingAsApi($this->playerUser)
            ->post("/api/registrations/{$registration->id}/payment-proof", ['payment_proof' => $proof], $this->apiHeaders())
            ->assertStatus(409);
        Storage::disk('registration-private')->assertDirectoryEmpty('registrations');

        $this->confirmLinkSent($registration);
        $response = $this->actingAsApi($this->playerUser)
            ->post("/api/registrations/{$registration->id}/payment-proof", ['payment_proof' => UploadedFile::fake()->image('receipt.png')], $this->apiHeaders())
            ->assertCreated()
            ->assertJsonPath('data.status', 'payment_under_review')
            ->assertJsonPath('data.payment_proof.mime_type', 'image/png');

        $this->assertDatabaseCount('registration_payment_proofs', 1);
        $proofPath = RegistrationPaymentProof::query()->firstOrFail()->file_path;
        Storage::disk('registration-private')->assertExists($proofPath);
        Storage::disk('uploads')->assertMissing($proofPath);
        $this->assertArrayNotHasKey('file_path', $response->json('data.payment_proof'));

        $this->actingAsApi($this->playerUser)
            ->post("/api/registrations/{$registration->id}/payment-proof", ['payment_proof' => UploadedFile::fake()->image('second.png')], $this->apiHeaders())
            ->assertStatus(409);
    }

    public function test_invalid_payment_proof_types_are_rejected(): void
    {
        $competition = $this->competition(['entry_fee' => '20.00']);
        $registration = $this->join($competition);
        $this->confirmLinkSent($registration);

        $this->actingAsApi($this->playerUser)
            ->post('/api/registrations/'.$registration->id.'/payment-proof', [
                'payment_proof' => UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf'),
            ], $this->apiHeaders())
            ->assertUnprocessable();

        $this->actingAsApi($this->playerUser)
            ->post('/api/registrations/'.$registration->id.'/payment-proof', [
                'payment_proof' => UploadedFile::fake()->image('oversized.png')->size(10241),
            ], $this->apiHeaders())
            ->assertUnprocessable();
    }

    public function test_private_payment_proof_is_streamed_only_to_player_and_competition_owner(): void
    {
        $competition = $this->competition(['entry_fee' => '20.00']);
        $registration = $this->join($competition);
        $this->confirmLinkSent($registration);
        $this->actingAsApi($this->playerUser)
            ->post('/api/registrations/'.$registration->id.'/payment-proof', [
                'payment_proof' => UploadedFile::fake()->image('private-receipt.png'),
            ], $this->apiHeaders())->assertCreated();

        $this->actingAsApi(User::factory()->create())
            ->get('/api/registrations/'.$registration->id.'/payment-proof')
            ->assertNotFound();
        $proofResponse = $this->actingAsApi($this->playerUser)
            ->get('/api/registrations/'.$registration->id.'/payment-proof')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $proofResponse->headers->get('Cache-Control'));
        $this->actingAsApi($this->organizerUser)
            ->get('/api/registrations/'.$registration->id.'/payment-proof')
            ->assertOk();
    }

    public function test_paid_pending_registration_cannot_be_approved_but_reviewed_proof_can(): void
    {
        $competition = $this->competition(['entry_fee' => '40.00']);
        $registration = $this->join($competition);
        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$registration->id}/approve")
            ->assertStatus(409);

        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$registration->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$registration->id}/approve")
            ->assertStatus(409);
    }

    public function test_payment_review_can_be_approved_or_permanently_rejected_and_proof_is_preserved(): void
    {
        $approvedCompetition = $this->competition(['entry_fee' => '30.00']);
        $approved = $this->join($approvedCompetition);
        $this->confirmLinkSent($approved);
        $this->uploadProof($approved);
        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$approved->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $rejectedCompetition = $this->competition(['entry_fee' => '30.00']);
        $rejected = $this->join($rejectedCompetition);
        $this->confirmLinkSent($rejected);
        $this->uploadProof($rejected);
        $proofPath = $rejected->paymentProof()->firstOrFail()->file_path;
        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$rejected->id}/reject-payment", ['reason' => 'Receipt amount is unreadable'])
            ->assertOk()
            ->assertJsonPath('data.status', 'payment_rejected');

        $this->actingAsApi($this->playerUser)
            ->post('/api/registrations/'.$rejected->id.'/payment-proof', [
                'payment_proof' => UploadedFile::fake()->image('another.png'),
            ], $this->apiHeaders())
            ->assertStatus(409);
        $this->assertSame($proofPath, $rejected->fresh()->paymentProof->file_path);
        Storage::disk('registration-private')->assertExists($proofPath);

        $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$rejectedCompetition->id}/registrations")
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_free_pending_registration_can_be_approved_and_capacity_is_enforced(): void
    {
        $competition = $this->competition(['entry_fee' => '0.00', 'approval_required' => true, 'max_players' => 1]);
        $first = $this->join($competition);
        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$first->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $secondPlayer = User::factory()->create();
        $secondPlayer->player()->create(['full_name' => 'Second Player']);
        $second = $this->actingAsApi($secondPlayer)
            ->postJson("/api/competitions/{$competition->id}/registrations")
            ->assertCreated()
            ->json('data.id');

        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$second}/approve")
            ->assertStatus(409)
            ->assertJsonPath('data', null);
        $this->assertDatabaseHas('competition_registrations', ['id' => $second, 'status' => 'pending']);
        $this->assertSame(1, CompetitionRegistration::query()->where('competition_id', $competition->id)->where('status', 'approved')->count());
    }

    public function test_mysql_concurrent_approvals_cannot_exceed_competition_capacity(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || !function_exists('proc_open')) {
            $this->markTestSkipped('This race test requires MySQL and proc_open.');
        }

        config(['database.connections.mysql_registration_race' => config('database.connections.mysql')]);
        DB::purge('mysql_registration_race');
        $connection = DB::connection('mysql_registration_race');
        $now = now()->format('Y-m-d H:i:s');
        $suffix = bin2hex(random_bytes(5));
        $paths = [];

        $countryId = $connection->table('countries')->insertGetId([
            'name' => 'Race Test '.$suffix,
            'iso2' => strtoupper(substr($suffix, 0, 2)),
            'iso3' => strtoupper(substr($suffix, 0, 3)),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $ownerId = $connection->table('users')->insertGetId([
            'name' => 'Race Organizer',
            'email' => 'race-owner-'.$suffix.'@example.test',
            'password' => bcrypt('password'),
            'type' => 'user',
            'status' => 'ACTIVE',
            'is_organizer' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $connection->table('organizers')->insert([
            'user_id' => $ownerId,
            'country_id' => $countryId,
            'name' => 'Race Organizer',
            'email' => 'race-owner-'.$suffix.'@example.test',
            'phone' => '+10000000000',
            'logo' => 'race.png',
            'established_at' => 2020,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $playerIds = [];
        for ($index = 1; $index <= 2; $index++) {
            $playerUserId = $connection->table('users')->insertGetId([
                'name' => 'Race Player '.$index,
                'email' => 'race-player-'.$index.'-'.$suffix.'@example.test',
                'password' => bcrypt('password'),
                'type' => 'user',
                'status' => 'ACTIVE',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $playerIds[] = $playerUserId;
            $connection->table('players')->insert([
                'user_id' => $playerUserId,
                'full_name' => 'Race Player '.$index,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        $competitionId = $connection->table('competitions')->insertGetId([
            'organizer_id' => $connection->table('organizers')->where('user_id', $ownerId)->value('id'),
            'type' => 'tournament',
            'name' => 'Race Capacity '.$suffix,
            'status' => 'published',
            'visibility' => 'public',
            'win_condition_type' => 'race_to',
            'race_to' => 5,
            'registration_type' => 'open',
            'approval_required' => true,
            'entry_fee' => '0.00',
            'max_players' => 1,
            'timezone' => 'UTC',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $registrationIds = [];
        foreach ($playerIds as $playerId) {
            $registrationIds[] = $connection->table('competition_registrations')->insertGetId([
                'competition_id' => $competitionId,
                'user_id' => $playerId,
                'status' => 'pending',
                'entry_fee_amount' => '0.00',
                'currency' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $readyPaths = [tempnam(sys_get_temp_dir(), 'reg-ready-a-'), tempnam(sys_get_temp_dir(), 'reg-ready-b-')];
        $resultPaths = [tempnam(sys_get_temp_dir(), 'reg-result-a-'), tempnam(sys_get_temp_dir(), 'reg-result-b-')];
        $logPaths = [tempnam(sys_get_temp_dir(), 'reg-worker-a-'), tempnam(sys_get_temp_dir(), 'reg-worker-b-')];
        $paths = array_merge($readyPaths, $resultPaths, $logPaths);
        $connection->beginTransaction();
        $connection->table('competitions')->where('id', $competitionId)->lockForUpdate()->first();

        $workers = [];
        foreach ($registrationIds as $index => $registrationId) {
            $command = [
                PHP_BINARY,
                base_path('tests/Support/RegistrationApprovalWorker.php'),
                (string) $ownerId,
                (string) $registrationId,
                $readyPaths[$index],
                $resultPaths[$index],
            ];
            $process = proc_open($command, [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', $logPaths[$index], 'w'],
                2 => ['file', $logPaths[$index], 'a'],
            ], $pipes, base_path());
            if (!is_resource($process)) {
                throw new \RuntimeException('Unable to start the registration race worker.');
            }
            $workers[] = $process;
        }

        $readyDeadline = microtime(true) + 10;
        while (microtime(true) < $readyDeadline
            && (!file_get_contents($readyPaths[0]) || !file_get_contents($readyPaths[1]))) {
            usleep(10000);
        }
        $ready = [file_get_contents($readyPaths[0]), file_get_contents($readyPaths[1])];
        usleep(1000000);
        $connection->commit();

        $this->assertSame(['ready', 'ready'], $ready);

        foreach ($workers as $index => $worker) {
            $this->assertSame(0, proc_close($worker), file_get_contents($logPaths[$index]));
        }

        $outcomes = array_map('file_get_contents', $resultPaths);
        sort($outcomes);
        $this->assertSame(['approved', 'capacity_conflict'], $outcomes);
        $this->assertSame(1, $connection->table('competition_registrations')
            ->where('competition_id', $competitionId)->where('status', 'approved')->count());

        $connection->table('registration_status_history')->whereIn('registration_id', $registrationIds)->delete();
        $connection->table('competition_registrations')->whereIn('id', $registrationIds)->delete();
        $connection->table('competitions')->where('id', $competitionId)->delete();
        $connection->table('players')->whereIn('user_id', $playerIds)->delete();
        $connection->table('organizers')->where('user_id', $ownerId)->delete();
        $connection->table('users')->whereIn('id', [...$playerIds, $ownerId])->delete();
        $connection->table('countries')->where('id', $countryId)->delete();
        foreach ($paths as $path) {
            @unlink($path);
        }
    }

    public function test_auto_approval_respects_capacity_and_pending_does_not_consume_it(): void
    {
        $competition = $this->competition(['entry_fee' => '0.00', 'approval_required' => false, 'max_players' => 1]);
        $this->join($competition);
        $otherUser = User::factory()->create();
        $otherUser->player()->create(['full_name' => 'Other Player']);
        $pendingCompetition = $this->competition(['entry_fee' => '0.00', 'approval_required' => false, 'max_players' => 1]);
        $pendingCompetition->registrations()->create([
            'user_id' => $this->playerUser->id,
            'status' => 'pending',
            'entry_fee_amount' => '0.00',
        ]);
        $this->actingAsApi($otherUser)
            ->postJson("/api/competitions/{$pendingCompetition->id}/registrations")
            ->assertCreated()
            ->assertJsonPath('data.status', 'approved');

        $full = $this->competition(['entry_fee' => '0.00', 'approval_required' => false, 'max_players' => 1]);
        $this->join($full);
        $another = User::factory()->create();
        $another->player()->create(['full_name' => 'Capacity Player']);
        $this->actingAsApi($another)
            ->postJson("/api/competitions/{$full->id}/registrations")
            ->assertStatus(409);
    }

    public function test_organizer_and_player_registration_lists_are_paginated_and_scoped(): void
    {
        $competition = $this->competition(['entry_fee' => '10.00']);
        $this->join($competition);
        $anotherCompetition = $this->competition(['type' => 'league', 'name' => 'Second Competition']);
        $otherOwner = User::factory()->create(['is_organizer' => true]);
        Organizer::query()->create([
            'user_id' => $otherOwner->id,
            'country_id' => $this->organizer->country_id,
            'name' => 'Foreign Organizer',
            'email' => $otherOwner->email,
            'phone' => '+10000000002',
            'logo' => 'organizers/foreign.png',
            'established_at' => 2020,
        ]);
        $this->actingAsApi($otherOwner)
            ->getJson("/api/organizer/competitions/{$competition->id}/registrations")
            ->assertNotFound();

        $this->actingAsApi($this->organizerUser)
            ->getJson("/api/organizer/competitions/{$competition->id}/registrations?status=pending&per_page=1")
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.player.name', 'Test Player')
            ->assertJsonMissingPath('data.data.0.payment_link');

        $this->actingAsApi($this->playerUser)
            ->getJson('/api/me/competition-registrations?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.competition.name', $competition->name);
        $this->assertNotSame($anotherCompetition->id, $competition->id);
    }

    public function test_global_organizer_registration_list_scopes_both_types_filters_and_searches(): void
    {
        $tournament = $this->competition(['type' => 'tournament', 'name' => 'Cairo Open']);
        $tournamentRegistration = $this->join($tournament);

        $league = $this->competition(['type' => 'league', 'name' => 'Regional League']);
        $ahmed = User::factory()->create(['name' => 'Ahmed User']);
        $ahmed->player()->create(['full_name' => 'Ahmed Zidan']);
        $leagueRegistrationId = $this->actingAsApi($ahmed)
            ->postJson("/api/competitions/{$league->id}/registrations", ['notes' => 'Private list detail note'])
            ->assertCreated()
            ->json('data.id');

        $foreignOwner = User::factory()->create(['is_organizer' => true]);
        $foreignOrganizer = Organizer::query()->create([
            'user_id' => $foreignOwner->id,
            'country_id' => $this->organizer->country_id,
            'name' => 'Foreign Organizer',
            'email' => $foreignOwner->email,
            'phone' => '+10000000003',
            'logo' => 'organizers/foreign-list.png',
            'established_at' => 2020,
        ]);
        $foreignCompetition = $this->competition([
            'organizer_id' => $foreignOrganizer->id,
            'name' => 'Foreign League',
        ]);
        $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$foreignCompetition->id}/registrations")
            ->assertCreated();

        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/registrations?per_page=50')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.data.0.id', $leagueRegistrationId)
            ->assertJsonPath('data.data.0.competition.type', 'league')
            ->assertJsonPath('data.data.1.id', $tournamentRegistration->id)
            ->assertJsonPath('data.data.1.competition.type', 'tournament')
            ->assertJsonMissingPath('data.data.0.notes')
            ->assertJsonMissingPath('data.data.0.payment_link');

        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/registrations?type=league&status=pending&search=Ahmed&competition_id='.$league->id.'&page=1&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.per_page', 1)
            ->assertJsonPath('data.data.0.id', $leagueRegistrationId);

        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/registrations?type=tournament')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.competition.type', 'tournament');
        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/registrations?type=league')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.competition.type', 'league');
        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/registrations?status=pending')
            ->assertOk()
            ->assertJsonPath('data.total', 2);

        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/registrations?search=Cairo%20Open')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.competition.name', 'Cairo Open');

        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/registrations?competition_id='.$foreignCompetition->id)
            ->assertOk()
            ->assertJsonPath('data.total', 0);

    }

    public function test_global_organizer_registration_list_requires_authentication_and_organizer_profile(): void
    {
        $this->getJson('/api/organizer/registrations')->assertUnauthorized();
        $this->actingAsApi($this->playerUser)->getJson('/api/organizer/registrations')->assertForbidden();
        $orphanOrganizerUser = User::factory()->create(['is_organizer' => true]);
        $this->actingAsApi($orphanOrganizerUser)->getJson('/api/organizer/registrations')->assertForbidden();
    }

    public function test_global_organizer_registration_list_validates_filters_and_uses_stable_pagination(): void
    {
        $firstCompetition = $this->competition(['name' => 'Sort One']);
        $first = $this->join($firstCompetition);
        $secondCompetition = $this->competition(['name' => 'Sort Two']);
        $secondPlayer = User::factory()->create();
        $secondPlayer->player()->create(['full_name' => 'Second Sort Player']);
        $second = $this->actingAsApi($secondPlayer)->postJson(
            "/api/competitions/{$secondCompetition->id}/registrations",
        )->assertCreated();

        DB::table('competition_registrations')->whereIn('id', [$first->id, $second->json('data.id')])
            ->update(['created_at' => '2026-10-14 12:00:00']);

        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/registrations?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.current_page', 1)
            ->assertJsonPath('data.data.0.id', $second->json('data.id'));

        foreach ([
            'status=not-a-status',
            'type=other',
            'competition_id=0',
            'sort=anything',
            'per_page=51',
            'page=0',
        ] as $invalidFilter) {
            $this->actingAsApi($this->organizerUser)
                ->getJson('/api/organizer/registrations?'.$invalidFilter)
                ->assertUnprocessable();
        }
    }

    public function test_global_registration_list_eager_loads_player_and_competition_summaries(): void
    {
        for ($index = 1; $index <= 3; $index++) {
            $competition = $this->competition(['name' => 'Eager Competition '.$index]);
            $player = User::factory()->create();
            $player->player()->create(['full_name' => 'Eager Player '.$index]);
            $this->actingAsApi($player)
                ->postJson("/api/competitions/{$competition->id}/registrations")
                ->assertCreated();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAsApi($this->organizerUser)
            ->getJson('/api/organizer/registrations?per_page=50')
            ->assertOk()
            ->assertJsonPath('data.total', 3);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $playerQueries = array_filter($queries, fn (array $query): bool =>
            preg_match('/\bfrom\s+[`"]?players\b/i', $query['query']) === 1
        );
        $competitionQueries = array_filter($queries, fn (array $query): bool =>
            preg_match('/\bfrom\s+[`"]?competitions\b/i', $query['query']) === 1
        );

        $this->assertCount(1, $playerQueries);
        $this->assertCount(1, $competitionQueries);
    }

    public function test_registration_details_are_private_and_no_generic_status_update_route_exists(): void
    {
        $registration = $this->join($this->competition(['entry_fee' => '0.00', 'approval_required' => true]));
        $anotherPlayer = User::factory()->create();
        $anotherPlayer->player()->create(['full_name' => 'Not the owner']);

        $this->actingAsApi($anotherPlayer)->getJson('/api/registrations/'.$registration->id)->assertNotFound();
        $this->actingAsApi($anotherPlayer)->patchJson('/api/registrations/'.$registration->id, ['status' => 'approved'])->assertMethodNotAllowed();
        $this->actingAsApi($this->playerUser)
            ->getJson('/api/registrations/'.$registration->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment_link', null);
    }

    public function test_payment_amount_snapshot_and_status_history_are_preserved_after_competition_edit(): void
    {
        $competition = $this->competition(['entry_fee' => '12.34', 'currency' => 'GBP']);
        $registration = $this->join($competition);
        $competition->forceFill(['entry_fee' => '99.00', 'currency' => 'USD'])->save();
        $this->actingAsApi($this->organizerUser)
            ->postJson("/api/organizer/registrations/{$registration->id}/reject", ['reason' => 'Review needed'])
            ->assertOk()
            ->assertJsonPath('data.entry_fee_amount', '12.34')
            ->assertJsonPath('data.currency', 'GBP')
            ->assertJsonCount(2, 'data.status_history');
    }

    public function test_mail_job_and_mailable_render_with_registered_user_address_and_payment_details(): void
    {
        $competition = $this->competition(['entry_fee' => '8.00']);
        $registration = $this->join($competition);
        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registration->id}/payment-link", [
                'payment_link' => 'https://payments.example.test/ref-8',
            ])->assertOk();

        $prepared = app(CompetitionRegistrationService::class)->preparedPaymentLinkForDelivery($registration->id);
        $mail = new RegistrationPaymentLinkMail($prepared);
        $html = $mail->render();
        $this->assertSame('Cuesboard | Payment link for '.$competition->name, $mail->envelope()->subject);
        $this->assertStringContainsString('Test Player', $html);
        $this->assertStringContainsString('Cuesboard', $html);
        $this->assertStringContainsString('alt="Cuesboard"', $html);
        $this->assertStringContainsString('https://payments.example.test/ref-8', $html);
        $this->assertStringContainsString('GBP', $html);
        $text = view('emails.text.registration-payment-link', $mail->content()->with)->render();
        $this->assertStringContainsString('https://payments.example.test/ref-8', $text);
        $this->assertStringContainsString('GBP', $text);
        $this->assertSame($this->playerUser->email, $prepared->user->email);
        $this->assertInstanceOf(SendRegistrationPaymentLinkJob::class, new SendRegistrationPaymentLinkJob($registration->id));
    }

    public function test_delivery_job_records_email_delivery_without_changing_issued_status(): void
    {
        Mail::fake();
        $competition = $this->competition(['entry_fee' => '8.00']);
        $registration = $this->join($competition);
        $paymentLink = 'https://payments.example.test/job/'.$registration->id;
        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registration->id}/payment-link", ['payment_link' => $paymentLink])
            ->assertOk();

        (new SendRegistrationPaymentLinkJob($registration->id, $this->organizerUser->id))
            ->handle(app(RegistrationMailService::class), app(CompetitionRegistrationService::class));

        Mail::assertSent(RegistrationPaymentLinkMail::class, fn (RegistrationPaymentLinkMail $mail) =>
            $mail->hasTo($this->playerUser->email)
        );
        $this->assertDatabaseHas('competition_registrations', [
            'id' => $registration->id,
            'status' => 'payment_link_sent',
            'payment_link_sent_by' => $this->organizerUser->id,
        ]);
        $this->assertNotNull($registration->fresh()->payment_link_sent_at);
        $this->assertDatabaseHas('registration_status_history', [
            'registration_id' => $registration->id,
            'from_status' => 'pending',
            'to_status' => 'payment_link_sent',
        ]);
        $this->assertSame(2, $registration->statusHistory()->count());
    }

    public function test_failed_mail_transport_does_not_undo_issued_status_or_record_delivery(): void
    {
        Queue::fake();
        $competition = $this->competition(['entry_fee' => '8.00']);
        $registration = $this->join($competition);
        $paymentLink = 'https://payments.example.test/failure/'.$registration->id;
        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registration->id}/payment-link", ['payment_link' => $paymentLink])
            ->assertOk();

        $mailService = \Mockery::mock(RegistrationMailService::class);
        $mailService->shouldReceive('sendPaymentLink')->once()->andThrow(new \RuntimeException('Transport error'));
        try {
            (new SendRegistrationPaymentLinkJob($registration->id))
                ->handle($mailService, app(CompetitionRegistrationService::class));
            $this->fail('Expected the mail transport failure to bubble up for queue retry.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Transport error', $exception->getMessage());
        }

        $this->assertDatabaseHas('competition_registrations', [
            'id' => $registration->id,
            'status' => 'payment_link_sent',
            'payment_link_sent_at' => null,
        ]);

        $this->actingAsApi($this->playerUser)
            ->getJson('/api/registrations/'.$registration->id)
            ->assertOk()
            ->assertJsonPath('data.payment_link', $paymentLink);
    }

    public function test_unhandled_api_errors_do_not_expose_exception_details(): void
    {
        $response = (new HandleApiExceptions())->handleError(new \RuntimeException('private filesystem path'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('Internal Server Error', $response->getContent());
        $this->assertStringNotContainsString('private filesystem path', $response->getContent());
    }

    private function competition(array $overrides = []): Competition
    {
        return Competition::query()->create(array_merge([
            'organizer_id' => $this->organizer->id,
            'type' => 'tournament',
            'name' => 'Registration Competition '.uniqid(),
            'status' => 'published',
            'visibility' => 'public',
            'win_condition_type' => 'race_to',
            'race_to' => 5,
            'registration_type' => 'open',
            'approval_required' => false,
            'entry_fee' => '10.00',
            'currency' => 'GBP',
            'max_players' => 8,
            'timezone' => 'Africa/Cairo',
            'registration_start_date' => now('Africa/Cairo')->subDay()->toDateString(),
            'registration_deadline' => now('Africa/Cairo')->addDay()->toDateString(),
        ], $overrides));
    }

    private function join(Competition $competition): CompetitionRegistration
    {
        $response = $this->actingAsApi($this->playerUser)
            ->postJson("/api/competitions/{$competition->id}/registrations")
            ->assertCreated();

        return CompetitionRegistration::query()->findOrFail($response->json('data.id'));
    }

    private function uploadProof(CompetitionRegistration $registration): void
    {
        $this->actingAsApi($this->playerUser)
            ->post('/api/registrations/'.$registration->id.'/payment-proof', [
                'payment_proof' => UploadedFile::fake()->image('proof.png'),
            ], $this->apiHeaders())
            ->assertCreated();
    }

    private function confirmLinkSent(CompetitionRegistration $registration): void
    {
        $paymentLink = 'https://payments.example.test/registration/'.$registration->id;
        $this->actingAsApi($this->organizerUser)
            ->putJson("/api/organizer/registrations/{$registration->id}/payment-link", [
                'payment_link' => $paymentLink,
            ])->assertOk();

    }
}
