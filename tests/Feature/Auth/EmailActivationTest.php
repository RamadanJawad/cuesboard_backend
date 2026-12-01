<?php

namespace Tests\Feature\Auth;

use App\Mail\VerificationCodeMail;
use App\Models\ForgetPassword;
use App\Models\User;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class EmailActivationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
    }

    public function test_registration_sends_one_verification_email_without_exposing_the_code(): void
    {
        Mail::fake();
        $email = 'new-player@example.test';
        $response = $this->postJson('/api/auth/register', [
            'name' => 'New Player', 'email' => $email, 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonMissingPath('data.verification_code');
        $user = User::where('email', $email)->firstOrFail();
        Mail::assertSent(VerificationCodeMail::class, 1);
        Mail::assertSent(VerificationCodeMail::class, function (VerificationCodeMail $mail) use ($user, $email) {
            $this->assertSame($user->verification_code, $mail->code);
            $this->assertSame('Verify your Cuesboard account', $mail->envelope()->subject);
            $this->assertStringContainsString($mail->code, $mail->render());
            $this->assertStringContainsString($mail->code, view('emails.text.verification', ['code' => $mail->code, 'isEmailChange' => false])->render());
            return $mail->hasTo($email) && !$mail->isEmailChange;
        });
    }

    public function test_login_resends_verification_only_after_the_saved_code_expires(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->create(['verification_code' => '1111', 'verification_code_expires_at' => now()->subMinute()]);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertForbidden();
        $user->refresh();
        Mail::assertSent(VerificationCodeMail::class, 1);
        Mail::assertSent(VerificationCodeMail::class, fn ($mail) => $mail->hasTo($user->email) && $mail->code === $user->verification_code);
        $this->assertTrue($user->verification_code_expires_at->isFuture());
    }

    public function test_password_reset_sends_both_templates_to_the_matching_account(): void
    {
        $user = User::factory()->create(['name' => 'Reset Player']);
        Mail::shouldReceive('send')->once()->andReturnUsing(function ($views, $data, $callback) use ($user): void {
            $this->assertSame(['html' => 'emails.forget-password', 'text' => 'emails.text.forget-password'], $views);
            $this->assertSame(ForgetPassword::whereKey($user->email)->value('code'), $data['code']);
            foreach ($views as $view) $this->assertStringContainsString($data['code'], view($view, $data)->render());
            $message = new Message(new Email());
            $callback($message);
            $this->assertSame($user->email, $message->getSymfonyMessage()->getTo()[0]->getAddress());
            $this->assertSame('Reset your Cuesboard password', $message->getSymfonyMessage()->getSubject());
        });
        $this->postJson('/api/auth/forget-password', ['email' => $user->email])->assertOk();
    }

    public function test_email_change_sends_code_only_to_the_new_address(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $email = 'updated-address@example.test';
        $this->actingAsApi($user)->putJson('/api/profile/email', ['email' => $email])->assertOk()->assertJsonMissingPath('data.verification_code');
        $user->refresh();
        Mail::assertSent(VerificationCodeMail::class, 1);
        Mail::assertSent(VerificationCodeMail::class, fn ($mail) => $mail->hasTo($email) && $mail->isEmailChange && $mail->code === $user->temp_email_verification_code && $mail->envelope()->subject === 'Verify your new Cuesboard email');
    }

    public function test_non_expired_login_and_unknown_password_reset_send_no_email(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->create(['verification_code' => '2468', 'verification_code_expires_at' => now()->addMinutes(5)]);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertForbidden();
        $this->postJson('/api/auth/forget-password', ['email' => 'missing@example.test'])->assertOk();
        Mail::assertNothingOutgoing();
    }
}
