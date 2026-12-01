<?php

namespace Tests\Feature\Auth;

use App\Mail\VerificationCodeMail;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialUser;
use Mockery;
use Tests\TestCase;

class FacebookAuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.frontend_url' => 'https://cuesboard.com', 'services.facebook' => [
            'client_id' => 'test', 'client_secret' => 'test', 'redirect' => 'https://backend.cuesboard.com/auth/facebook/callback',
        ]]);
        Mail::fake();
    }

    private function identity(?string $email = 'fb@example.test', string $id = 'fb-123'): void
    {
        $identity = (new SocialUser)->map(['id' => $id, 'name' => 'Facebook Person', 'email' => $email]);
        $provider = Mockery::mock();
        $provider->shouldReceive('fields')->once()->with(['id', 'name', 'email'])->andReturnSelf();
        $provider->shouldReceive('user')->once()->andReturn($identity);
        Socialite::shouldReceive('driver')->once()->with('facebook')->andReturn($provider);
    }

    private function fragment($response, string $key): string
    {
        $url = $response->headers->get('Location');
        $this->assertStringStartsWith('https://cuesboard.com/auth/facebook/callback#', $url);
        parse_str(parse_url($url, PHP_URL_FRAGMENT), $fragment);
        $this->assertArrayHasKey($key, $fragment);
        return $fragment[$key];
    }

    public function test_missing_configuration_and_real_redirect_state(): void
    {
        config(['services.facebook.client_id' => null]);
        $this->get('/auth/facebook/redirect')->assertStatus(503);
        config(['services.facebook.client_id' => 'test']);
        $response = $this->get('/auth/facebook/redirect')->assertRedirect();
        $url = $response->headers->get('Location');
        $this->assertStringStartsWith('https://www.facebook.com/v23.0/dialog/oauth?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertNotEmpty($query['state']);
        $this->assertStringContainsString('email', $query['scope']);
        $this->get('/auth/facebook/callback?state=wrong&code=x')->assertRedirect();
        $this->assertSame('invalid_state', $this->fragment($this->get('/auth/facebook/callback?state=wrong&error=access_denied'), 'error'));
    }

    public function test_new_user_with_no_email_completes_verification_without_fake_data(): void
    {
        $this->identity(null);
        $code = $this->fragment($this->get('/auth/facebook/callback')->assertRedirect(), 'complete');
        $this->assertDatabaseCount('users', 0);
        $this->postJson('/api/auth/facebook/complete', ['code' => $code, 'email' => 'person@example.test'])->assertOk();
        $this->assertDatabaseCount('users', 0);
        $otp = null;
        Mail::assertQueued(VerificationCodeMail::class, function ($mail) use (&$otp) { $otp = $mail->code; return $mail->hasTo('person@example.test'); });
        $this->postJson('/api/auth/facebook/verify', ['code' => $code, 'verification_code' => 'xxxx'])->assertUnprocessable();
        $response = $this->postJson('/api/auth/facebook/verify', ['code' => $code, 'verification_code' => $otp])->assertOk();
        $response->assertJsonPath('data.user.email', 'person@example.test')->assertJsonPath('data.token_type', 'Bearer')->assertJsonStructure(['data' => ['user', 'token', 'token_type']]);
        $user = User::where('email', 'person@example.test')->firstOrFail();
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('facebook', $user->provider_name);
        $this->assertSame('fb-123', $user->provider_id);
        $this->assertFalse($user->player_profile_complete);
        $this->assertFalse($user->organizer_profile_complete);
        $this->assertNull($user->player);
        $this->assertNull($user->organizer);
        $this->postJson('/api/auth/facebook/verify', ['code' => $code, 'verification_code' => $otp])->assertUnprocessable();
    }

    public function test_existing_user_handoff_is_isolated_single_use_and_rechecks_status(): void
    {
        $user = User::factory()->create(['provider_name' => 'facebook', 'provider_id' => 'fb-123']);
        $this->identity();
        $code = $this->fragment($this->get('/auth/facebook/callback')->assertRedirect(), 'code');
        $this->postJson('/api/auth/google/exchange', ['code' => $code])->assertUnprocessable();
        $this->postJson('/api/auth/facebook/exchange', ['code' => $code])->assertOk()->assertJsonPath('data.token_type', 'Bearer');
        $this->postJson('/api/auth/facebook/exchange', ['code' => $code])->assertUnprocessable();
        $code = str_repeat('b', 64);
        DB::table('oauth_handoffs')->insert(['user_id' => $user->id, 'code_hash' => hash('sha256', $code), 'expires_at' => now()->subSecond(), 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/auth/facebook/exchange', ['code' => $code])->assertUnprocessable();
        $code = str_repeat('c', 64);
        DB::table('oauth_handoffs')->insert(['user_id' => $user->id, 'code_hash' => hash('sha256', $code), 'expires_at' => now()->addMinute(), 'created_at' => now(), 'updated_at' => now()]);
        $user->update(['status' => 'BLOCKED']);
        $this->postJson('/api/auth/facebook/exchange', ['code' => $code])->assertUnprocessable();
    }

    public function test_google_handoff_cannot_be_exchanged_for_facebook(): void
    {
        $user = User::factory()->create(['provider_name' => 'google', 'provider_id' => 'google-123']);
        $code = str_repeat('d', 64);
        DB::table('oauth_handoffs')->insert(['user_id' => $user->id, 'code_hash' => hash('sha256', $code), 'expires_at' => now()->addMinute(), 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/auth/facebook/exchange', ['code' => $code])->assertUnprocessable();
        $this->postJson('/api/auth/google/exchange', ['code' => $code])->assertOk();
    }

    public function test_existing_email_is_not_linked(): void
    {
        User::factory()->create(['email' => 'fb@example.test', 'provider_name' => 'google', 'provider_id' => 'google-id']);
        $this->identity();
        $this->fragment($this->get('/auth/facebook/callback'), 'link');
        $this->assertDatabaseHas('users', ['provider_name' => 'google', 'provider_id' => 'google-id']);
    }

    public function test_blocked_user_cannot_login(): void
    {
        User::factory()->create(['provider_name' => 'facebook', 'provider_id' => 'fb-123', 'status' => 'BLOCKED']);
        $this->identity();
        $this->assertSame('account_unavailable', $this->fragment($this->get('/auth/facebook/callback'), 'error'));
    }

    public function test_password_account_conflict_and_google_identity_remain_unchanged(): void
    {
        $user = User::factory()->create(['email' => 'fb@example.test']);
        $this->identity();
        $this->fragment($this->get('/auth/facebook/callback'), 'link');
        $this->assertNull($user->fresh()->provider_name);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertJsonPath('data.token_type', 'Bearer');
    }

    public function test_completion_rejects_conflicts_expiration_and_bad_otp(): void
    {
        $this->identity(null);
        $code = $this->fragment($this->get('/auth/facebook/callback'), 'complete');
        $existing = User::factory()->create(['email' => 'existing@example.test']);
        $this->postJson('/api/auth/facebook/complete', ['code' => $code, 'email' => $existing->email])->assertUnprocessable();
        $this->postJson('/api/auth/facebook/complete', ['code' => $code, 'email' => 'new@example.test'])->assertOk();
        $actualOtp = null;
        Mail::assertQueued(VerificationCodeMail::class, function ($mail) use (&$actualOtp) { $actualOtp = $mail->code; return true; });
        $wrongOtp = $actualOtp === '9999' ? '9998' : '9999';
        $this->postJson('/api/auth/facebook/verify', ['code' => $code, 'verification_code' => $wrongOtp])->assertUnprocessable();
        DB::table('facebook_registration_attempts')->update(['expires_at' => now()->subSecond()]);
        $this->postJson('/api/auth/facebook/complete', ['code' => $code, 'email' => 'new@example.test'])->assertUnprocessable();
        $this->postJson('/api/auth/facebook/verify', ['code' => $code, 'verification_code' => '1234'])->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['provider_name' => 'facebook']);
    }

    public function test_google_callback_and_exchange_continue_to_work(): void
    {
        config(['services.google' => ['client_id' => 'test', 'client_secret' => 'test', 'redirect' => 'https://backend.cuesboard.com/auth/google/callback']]);
        $identity = (new SocialUser)->setRaw(['email_verified' => true])->map(['id' => 'google-id', 'name' => 'Google Person', 'email' => 'google@example.test']);
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($identity);
        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);
        $response = $this->get('/auth/google/callback')->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_FRAGMENT), $fragment);
        $this->postJson('/api/auth/google/exchange', ['code' => $fragment['code']])->assertOk()->assertJsonPath('data.user.email', 'google@example.test');
    }

    public function test_callback_rejects_invalid_state_and_denial(): void
    {
        $provider = Mockery::mock();
        $provider->shouldReceive('fields')->once()->andReturnSelf();
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->once()->with('facebook')->andReturn($provider);
        $this->assertSame('invalid_state', $this->fragment($this->get('/auth/facebook/callback'), 'error'));
        $this->assertSame('consent_denied', $this->fragment($this->withSession(['state' => 'abc'])->get('/auth/facebook/callback?error=access_denied&state=abc'), 'error'));
    }


    public function test_socialite_uses_state_and_reads_facebook_over_http(): void
    {
        $history = [];
        $mock = new MockHandler([
            new GuzzleResponse(200, [], json_encode(['access_token' => 'provider-token', 'token_type' => 'bearer'])),
            new GuzzleResponse(200, [], json_encode(['id' => 'real-driver-id', 'name' => 'Real Driver', 'email' => 'driver@example.test'])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        Socialite::extend('facebook', function ($app) use ($stack) {
            return (new \Laravel\Socialite\Two\FacebookProvider($app['request'], 'test', 'test', 'https://backend.cuesboard.com/auth/facebook/callback'))
                ->setHttpClient(new Client(['handler' => $stack]));
        });
        $redirect = $this->get('/auth/facebook/redirect')->assertRedirect();
        parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);
        Socialite::forgetDrivers();
        $response = $this->get('/auth/facebook/callback?'.http_build_query(['state' => $query['state'], 'code' => 'authorization-code']))->assertRedirect();
        $this->fragment($response, 'verify');
        $this->assertCount(2, $history);
        $this->assertSame('graph.facebook.com', $history[0]['request']->getUri()->getHost());
        $this->assertStringContainsString('/v23.0/oauth/access_token', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/v23.0/me', $history[1]['request']->getUri()->getPath());
        parse_str($history[1]['request']->getUri()->getQuery(), $graphQuery);
        $this->assertSame('id,name,email', $graphQuery['fields']);
        $this->assertArrayHasKey('appsecret_proof', $graphQuery);
    }


    public function test_facebook_email_is_automatically_sent_verification_and_used_to_register(): void
    {
        $this->identity('fb@example.test');
        $response = $this->get('/auth/facebook/callback')->assertRedirect();
        $code = $this->fragment($response, 'verify');
        $this->assertStringNotContainsString('fb@example.test', $response->headers->get('Location'));
        $this->assertDatabaseCount('users', 0);
        $otp = null;
        Mail::assertQueued(VerificationCodeMail::class, function ($mail) use (&$otp) { $otp = $mail->code; return $mail->hasTo('fb@example.test'); });
        $this->postJson('/api/auth/facebook/verify', ['code' => $code, 'verification_code' => $otp])
            ->assertOk()->assertJsonPath('data.user.email', 'fb@example.test')->assertJsonPath('data.token_type', 'Bearer');
        $this->assertDatabaseHas('users', ['email' => 'fb@example.test', 'provider_name' => 'facebook', 'provider_id' => 'fb-123']);
        $this->assertNotNull(User::where('email', 'fb@example.test')->firstOrFail()->email_verified_at);
        $this->postJson('/api/auth/facebook/verify', ['code' => $code, 'verification_code' => $otp])->assertUnprocessable();
    }

    public function test_automatic_verification_can_be_resent_without_retyping_email(): void
    {
        $this->identity('fb@example.test');
        $code = $this->fragment($this->get('/auth/facebook/callback'), 'verify');
        $this->postJson('/api/auth/facebook/complete', ['code' => $code])->assertOk()->assertJsonPath('data.requires_verification', true);
        Mail::assertQueued(VerificationCodeMail::class, 2);
        $attempt = DB::table('facebook_registration_attempts')->where('code_hash', hash('sha256', $code))->first();
        $this->assertSame('fb@example.test', $attempt->email);
        $this->assertSame(2, $attempt->verification_sends);
    }

    public function test_invalid_facebook_email_uses_manual_completion(): void
    {
        $this->identity('not-an-email');
        $code = $this->fragment($this->get('/auth/facebook/callback'), 'complete');
        Mail::assertNothingOutgoing();
        $this->postJson('/api/auth/facebook/complete', ['code' => $code])->assertUnprocessable()->assertJsonPath('errors.reason', 'email_required');
        $this->postJson('/api/auth/facebook/complete', ['code' => $code, 'email' => 'valid@example.test'])->assertOk();
    }

    public function test_matching_account_can_explicitly_link_only_after_authenticated_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'fb@example.test']);
        $this->identity();
        $code = $this->fragment($this->get('/auth/facebook/callback'), 'link');
        Mail::assertNothingOutgoing();
        $this->postJson('/api/auth/facebook/link', ['code' => $code])->assertUnauthorized();
        $other = User::factory()->create();
        $this->actingAsApi($other)->postJson('/api/auth/facebook/link', ['code' => $code])->assertUnprocessable();
        $this->assertNull($user->fresh()->provider_name);
        $this->actingAsApi($user)->postJson('/api/auth/facebook/link', ['code' => $code])->assertOk()->assertJsonPath('data.linked', true);
        $this->assertSame('facebook', $user->fresh()->provider_name);
        $this->assertSame('fb-123', $user->fresh()->provider_id);
        $this->postJson('/api/auth/facebook/link', ['code' => $code])->assertUnprocessable();
    }

    public function test_link_does_not_overwrite_google_identity_or_accept_expired_attempt(): void
    {
        $user = User::factory()->create(['email' => 'fb@example.test', 'provider_name' => 'google', 'provider_id' => 'google-id']);
        $this->identity();
        $code = $this->fragment($this->get('/auth/facebook/callback'), 'link');
        $this->actingAsApi($user)->postJson('/api/auth/facebook/link', ['code' => $code])->assertUnprocessable();
        $this->assertSame('google', $user->fresh()->provider_name);
        $user->forceFill(['provider_name' => null, 'provider_id' => null])->save();
        DB::table('facebook_registration_attempts')->update(['expires_at' => now()->subSecond()]);
        $this->postJson('/api/auth/facebook/link', ['code' => $code])->assertUnprocessable();
        $this->assertNull($user->fresh()->provider_name);
    }

    public function test_mail_queue_failure_does_not_leave_usable_registration_attempt(): void
    {
        $this->identity('fb@example.test');
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('delivery unavailable'));
        $this->assertSame('provider_unavailable', $this->fragment($this->get('/auth/facebook/callback'), 'error'));
        $this->assertDatabaseCount('facebook_registration_attempts', 0);
    }


    public function test_manual_email_conflict_supports_explicit_authenticated_link(): void
    {
        $user = User::factory()->create(['email' => 'owned@example.test']);
        $this->identity(null);
        $code = $this->fragment($this->get('/auth/facebook/callback'), 'complete');
        $this->postJson('/api/auth/facebook/complete', ['code' => $code, 'email' => $user->email])
            ->assertUnprocessable()->assertJsonPath('errors.reason', 'email_conflict');
        $this->assertNull($user->fresh()->provider_name);
        $this->actingAsApi($user)->postJson('/api/auth/facebook/link', ['code' => $code])->assertOk();
        $this->assertSame('facebook', $user->fresh()->provider_name);
    }

    public function test_email_claimed_before_verification_is_never_linked_or_registered(): void
    {
        $this->identity('fb@example.test');
        $code = $this->fragment($this->get('/auth/facebook/callback'), 'verify');
        $otp = null;
        Mail::assertQueued(VerificationCodeMail::class, function ($mail) use (&$otp) { $otp = $mail->code; return true; });
        $user = User::factory()->create(['email' => 'fb@example.test']);
        $this->postJson('/api/auth/facebook/verify', ['code' => $code, 'verification_code' => $otp])->assertUnprocessable();
        $this->assertNull($user->fresh()->provider_name);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_verification_attempt_limit_is_enforced(): void
    {
        $this->identity('fb@example.test');
        $code = $this->fragment($this->get('/auth/facebook/callback'), 'verify');
        $otp = null;
        Mail::assertQueued(VerificationCodeMail::class, function ($mail) use (&$otp) { $otp = $mail->code; return true; });
        $bad = $otp === '9999' ? '9998' : '9999';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/facebook/verify', ['code' => $code, 'verification_code' => $bad])->assertUnprocessable();
        }
        $this->travel(61)->seconds();
        $this->postJson('/api/auth/facebook/verify', ['code' => $code, 'verification_code' => $otp])->assertUnprocessable();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_blocked_and_unverified_accounts_cannot_link(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'fb@example.test']);
        $this->identity();
        $code = $this->fragment($this->get('/auth/facebook/callback'), 'link');
        $this->actingAsApi($user)->postJson('/api/auth/facebook/link', ['code' => $code])->assertUnprocessable();
        $user->forceFill(['email_verified_at' => now(), 'status' => 'BLOCKED'])->save();
        $this->actingAsApi($user)->postJson('/api/auth/facebook/link', ['code' => $code])->assertForbidden();
        $this->assertNull($user->fresh()->provider_name);
    }

}
