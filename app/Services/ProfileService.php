<?php

namespace App\Services;

use App\Events\VerificationCodeRequested;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use App\Support\PlaceholderEmail;

class ProfileService
{
    public function getUserProfile(User $authenticatedUser): ?User
    {
        $this->assertNotPlaceholder($authenticatedUser);
        return User::query()
            ->with(['player.country', 'organizer.country'])
            ->whereKey($authenticatedUser->getKey())
            ->where('type', 'user')
            ->first();
    }

    public function updateUserDetails(User $authenticatedUser, array $data): User
    {
        $user = User::query()->findOrFail($authenticatedUser->getKey());
        $this->assertNotPlaceholder($user);
        $user->fill($data)->save();

        return $user->fresh()->load(['player.country', 'organizer.country']);
    }

    /**
     * @return array{temp_email: string}
     */
    public function requestEmailChange(User $authenticatedUser, string $newEmail): array
    {
        if (PlaceholderEmail::isReserved($newEmail)) {
            throw ValidationException::withMessages(['email' => 'This email namespace is reserved.']);
        }
        $user = User::query()->findOrFail($authenticatedUser->getKey());
        $this->assertNotPlaceholder($user);
        $verificationCode = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

        $user->forceFill([
            'temp_email' => $newEmail,
            'temp_email_verification_code' => $verificationCode,
            'temp_email_verification_code_expires_at' => now()->addMinutes(10),
        ])->save();

        event(new VerificationCodeRequested($user, $newEmail, $verificationCode));

        return [
            'temp_email' => $newEmail,
        ];
    }

    public function verifyEmailChange(User $authenticatedUser, string $verificationCode): User
    {
        return DB::transaction(function () use ($authenticatedUser, $verificationCode): User {
            $user = User::query()
                ->whereKey($authenticatedUser->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $this->assertNotPlaceholder($user);
            if (PlaceholderEmail::isReserved($user->temp_email)) {
                throw ValidationException::withMessages(['email' => 'This email namespace is reserved.']);
            }

            if (
                !$user->temp_email
                || !$user->temp_email_verification_code
                || $user->temp_email_verification_code !== $verificationCode
                || !$user->temp_email_verification_code_expires_at
                || $user->temp_email_verification_code_expires_at->isPast()
            ) {
                throw ValidationException::withMessages([
                    'verification_code' => 'The email change code is invalid or has expired.',
                ]);
            }

            $emailIsInUse = User::query()
                ->where('email', $user->temp_email)
                ->where('id', '<>', $user->getKey())
                ->exists();

            if ($emailIsInUse) {
                throw ValidationException::withMessages([
                    'email' => 'The email address is already in use.',
                ]);
            }

            $user->forceFill([
                'email' => $user->temp_email,
                'email_verified_at' => now(),
                'temp_email' => null,
                'temp_email_verification_code' => null,
                'temp_email_verification_code_expires_at' => null,
            ])->save();

            return $user->fresh()->load(['player.country', 'organizer.country']);
        });
    }

    public function changePassword(User $authenticatedUser, string $newPassword): void
    {
        $user = User::query()->findOrFail($authenticatedUser->getKey());
        $this->assertNotPlaceholder($user);
        $user->forceFill([
            'password' => Hash::make($newPassword),
        ])->save();
    }

    private function assertNotPlaceholder(User $user): void
    {
        if ($user->is_placeholder) {
            throw new AuthorizationException('Placeholder players cannot manage an account profile.');
        }
    }
}
