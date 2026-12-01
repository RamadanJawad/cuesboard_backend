<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class GoogleAccountLinkingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google' => ['client_id' => 'client', 'client_secret' => 'secret', 'redirect' => 'https://backend.cuesboard.com/auth/google/callback'], 'services.frontend_url' => 'https://cuesboard.com']);
    }

    private function identity(string $id = 'google-id', ?string $email = 'google@example.com', bool $verified = true, ?string $name = 'Google User'): SocialiteUser
    {
        return (new SocialiteUser)->setRaw(['email_verified' => $verified])->map(['id' => $id, 'email' => $email, 'name' => $name]);
    }

    private function googleCallback(SocialiteUser $identity): string
    {
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->once()->andReturn($identity);
        $manager = Mockery::mock();
        $manager->shouldReceive('driver')->with('google')->once()->andReturn($driver);
        Socialite::swap($manager);
        $url = $this->get('/auth/google/callback?code=provider&state=test')->assertRedirect()->headers->get('Location');

        return parse_url($url, PHP_URL_FRAGMENT);
    }

    public function test_verified_password_account_is_linked_and_can_sign_in_both_ways(): void
    {
        $email = 'owner@gmail.com';
        $this->postJson('/api/auth/register', [
            'name' => 'Original Name', 'email' => $email, 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated();
        $user = User::where('email', $email)->firstOrFail();
        $this->postJson('/api/auth/verify', ['email' => $email, 'verification_code' => $user->verification_code])->assertOk();
        $password = $user->fresh()->password;

        parse_str($this->googleCallback($this->identity(email: $email, name: null)), $fragment);
        $this->assertSame('google', $user->fresh()->provider_name);
        $this->assertSame('google-id', $user->fresh()->provider_id);
        $this->assertSame($password, $user->fresh()->password);
        $this->assertSame('Original Name', $user->fresh()->name);
        $this->assertSame(1, User::where('email', $email)->count());
        $response = $this->postJson('/api/auth/google/exchange', ['code' => $fragment['code']])->assertOk()
            ->assertJsonPath('data.user.id', $user->id)->assertJsonPath('data.token_type', 'Bearer');
        $this->withToken($response->json('data.token'))->getJson('/api/profile')->assertOk();
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'password123'])->assertOk()->assertJsonPath('data.user.id', $user->id);
        parse_str($this->googleCallback($this->identity(email: $email)), $returning);
        $this->postJson('/api/auth/google/exchange', ['code' => $returning['code']])->assertOk()->assertJsonPath('data.user.id', $user->id);
    }

    public function test_workspace_email_can_be_linked_when_google_is_authoritative(): void
    {
        $user = User::factory()->create(['email' => 'owner@company.example', 'email_verified_at' => now()]);
        $identity = $this->identity(email: $user->email);
        $identity->setRaw(['email_verified' => true, 'hd' => 'company.example']);
        $this->assertStringStartsWith('code=', $this->googleCallback($identity));
        $this->assertSame('google-id', $user->fresh()->provider_id);
    }

    public function test_unsafe_and_conflicting_accounts_are_not_linked(): void
    {
        $unverified = User::factory()->create(['email' => 'unverified@gmail.com', 'email_verified_at' => null]);
        $this->assertSame('error=email_conflict', $this->googleCallback($this->identity(email: $unverified->email)));
        $this->assertNull($unverified->fresh()->provider_id);
        $thirdParty = User::factory()->create(['email' => 'owner@example.com']);
        $this->assertSame('error=email_conflict', $this->googleCallback($this->identity(email: $thirdParty->email)));
        $this->assertNull($thirdParty->fresh()->provider_id);
        $facebook = User::factory()->create(['email' => 'facebook@gmail.com', 'provider_name' => 'facebook', 'provider_id' => 'facebook-id']);
        $this->assertSame('error=email_conflict', $this->googleCallback($this->identity(email: $facebook->email)));
        $this->assertSame('facebook-id', $facebook->fresh()->provider_id);
        $google = User::factory()->create(['email' => 'linked@gmail.com', 'provider_name' => 'google', 'provider_id' => 'another-google-id']);
        $this->assertSame('error=email_conflict', $this->googleCallback($this->identity(email: $google->email)));
        $this->assertSame('another-google-id', $google->fresh()->provider_id);
        $blocked = User::factory()->create(['email' => 'blocked@gmail.com', 'status' => 'BLOCKED']);
        $this->assertSame('error=email_conflict', $this->googleCallback($this->identity(email: $blocked->email)));
        $this->assertNull($blocked->fresh()->provider_id);
    }

    public function test_existing_google_identity_is_never_reassigned_to_another_email_account(): void
    {
        $linked = User::factory()->create(['email' => 'first@gmail.com', 'provider_name' => 'google', 'provider_id' => 'google-id']);
        $other = User::factory()->create(['email' => 'second@gmail.com']);
        parse_str($this->googleCallback($this->identity(email: $other->email)), $fragment);
        $this->postJson('/api/auth/google/exchange', ['code' => $fragment['code']])->assertOk()->assertJsonPath('data.user.id', $linked->id);
        $this->assertNull($other->fresh()->provider_id);
        $this->assertSame('google-id', $linked->fresh()->provider_id);
    }

    public function test_unverified_google_email_cannot_link_an_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'owner@gmail.com']);
        $this->assertSame('error=verified_email_required', $this->googleCallback($this->identity(email: $user->email, verified: false)));
        $this->assertNull($user->fresh()->provider_id);
    }
}
