<?php

namespace Tests\Feature\Auth;

use App\Models\ForgetPassword;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use App\Listeners\SendVerificationCodeEmail;
use Illuminate\Events\CallQueuedListener;
use Tests\TestCase;

class VerificationSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        Mail::fake();
    }

    public function test_verification_is_account_bound_expires_and_can_only_be_consumed_once(): void
    {
        $user = User::factory()->unverified()->create(['verification_code' => '1357', 'verification_code_expires_at' => now()->addMinutes(5)]);
        $other = User::factory()->unverified()->create(['verification_code' => '8642', 'verification_code_expires_at' => now()->addMinutes(5)]);
        $this->postJson('/api/auth/verify', ['email' => $other->email, 'verification_code' => '1357'])->assertUnprocessable();
        $this->postJson('/api/auth/verify', ['email' => $user->email, 'verification_code' => '9999'])->assertUnprocessable();
        $response = $this->postJson('/api/auth/verify', ['email' => $user->email, 'verification_code' => '1357'])->assertOk();
        $response->assertJsonMissingPath('data.user.verification_code');
        $this->assertNull($user->fresh()->verification_code);
        $this->postJson('/api/auth/verify', ['email' => $user->email, 'verification_code' => '1357'])->assertUnprocessable();
        $other->update(['verification_code_expires_at' => now()->subSecond()]);
        $this->postJson('/api/auth/verify', ['email' => $other->email, 'verification_code' => '8642'])->assertUnprocessable();
    }

    public function test_password_reset_code_is_bound_expires_and_is_consumed(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        ForgetPassword::create(['email' => $user->email, 'user_id' => $user->id, 'code' => '1357', 'expires_at' => now()->addMinutes(5)]);
        ForgetPassword::create(['email' => $other->email, 'user_id' => $other->id, 'code' => '8642', 'expires_at' => now()->subSecond()]);
        $payload = ['email' => $other->email, 'code' => '1357', 'password' => 'new-password', 'password_confirmation' => 'new-password'];
        $this->postJson('/api/auth/verify-forget-password', $payload)->assertUnprocessable();
        $payload['code'] = '8642';
        $this->postJson('/api/auth/verify-forget-password', $payload)->assertUnprocessable();
        $payload['email'] = $user->email;
        $payload['code'] = '1357';
        $this->postJson('/api/auth/verify-forget-password', $payload)->assertOk();
        $this->postJson('/api/auth/verify-forget-password', $payload)->assertUnprocessable();
    }

    public function test_sensitive_responses_and_serialized_models_hide_codes(): void
    {
        config(['app.env' => 'production', 'app.debug' => false]);
        $user = User::factory()->unverified()->create(['verification_code' => '1357', 'verification_code_expires_at' => now()->addMinutes(5)]);
        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertForbidden();
        $this->assertStringNotContainsString('1357', $response->getContent().json_encode($response->headers->all()));
        $this->assertArrayNotHasKey('verification_code', $user->toArray());
        $reset = ForgetPassword::create(['email' => $user->email, 'user_id' => $user->id, 'code' => '8642', 'expires_at' => now()->addMinutes(5)]);
        $this->assertArrayNotHasKey('code', $reset->toArray());
        $response = $this->postJson('/api/auth/forget-password', ['email' => $user->email])->assertOk();
        $code = $reset->fresh()->code;
        $this->assertStringNotContainsString($code, $response->getContent().json_encode($response->headers->all()));
        $this->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_verification_limits_apply_to_an_account_across_ips(): void
    {
        $user = User::factory()->unverified()->create(['verification_code' => '1357', 'verification_code_expires_at' => now()->addMinutes(5)]);
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$i])->postJson('/api/auth/verify', ['email' => $user->email, 'verification_code' => '9999'])->assertUnprocessable();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.6'])->postJson('/api/auth/verify', ['email' => $user->email, 'verification_code' => '1357'])->assertTooManyRequests();
    }

    public function test_queued_registration_dispatches_once(): void
    {
        Queue::fake();
        $this->postJson('/api/auth/register', ['name' => 'Player', 'email' => 'queue@example.test', 'password' => 'password123', 'password_confirmation' => 'password123'])->assertCreated();
        Queue::assertPushed(CallQueuedListener::class, fn ($job) => $job->class === SendVerificationCodeEmail::class);
        Queue::assertPushed(CallQueuedListener::class, 1);
    }

    public function test_synchronous_email_failure_is_not_reported_as_success_or_exposed(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('private-mail-secret'));
        $response = $this->postJson('/api/auth/register', ['name' => 'Player', 'email' => 'failure@example.test', 'password' => 'password123', 'password_confirmation' => 'password123'])->assertStatus(500);
        $this->assertStringNotContainsString('private-mail-secret', $response->getContent().json_encode($response->headers->all()));
    }
}
