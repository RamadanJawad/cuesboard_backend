<?php

namespace App\Services;

use App\Models\User;
use App\Events\ForgetPasswordRequested;
use App\Events\VerificationCodeRequested;
use App\Models\ForgetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use App\Support\PlaceholderEmail;

class AuthService
{
    public function register(array $data): User
    {
        if (PlaceholderEmail::isReserved($data['email'] ?? null)) {
            throw ValidationException::withMessages(['email' => 'This email namespace is reserved.']);
        }
        $verificationCode = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

        $user = User::create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => bcrypt($data['password']),
            'type'     => 'user',
            'status'   => 'ACTIVE',
            'verification_code' => $verificationCode,
            'verification_code_expires_at' => now()->addMinutes(10),
        ]);

        event(new VerificationCodeRequested($user, null, $verificationCode));

        return $user;
    }

    public function verify(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $user = User::where('email', $data['email'])->lockForUpdate()->first();

            if ($user && ($user->status !== 'ACTIVE' || $user->type !== 'user' || $user->is_placeholder)) {
                throw new AuthorizationException('This account is blocked or inactive.');
            }

            if (!$user || !$user->verification_code
                || !hash_equals($user->verification_code, $data['verification_code'])
                || !$user->verification_code_expires_at || $user->verification_code_expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'verification_code' => 'The verification code is invalid or has expired.',
                ]);
            }

            $user->forceFill([
                'email_verified_at' => now(),
                'verification_code' => null,
                'verification_code_expires_at' => null,
            ])->save();
            $user->refresh()->load(['player.country', 'organizer.country']);

            return [
                'user' => $user,
                'token' => $user->createToken('auth_token')->plainTextToken,
            ];
        });
    }

    public function login(array $credentials): ?array
    {
        $user = User::with(['player.country', 'organizer.country'])
            ->where('email', $credentials['email'])
            ->first();

        if (
            !$user
            || $user->is_placeholder
            || $user->type !== 'user'
            || $user->password === null
            || !Hash::check($credentials['password'], $user->password)
            || $user->status !== 'ACTIVE'
        ) {
            return null;
        }

        if (!$user->email_verified_at) {
            if (
                !$user->verification_code
                || !$user->verification_code_expires_at
                || $user->verification_code_expires_at->isPast()
            ) {
                $verificationCode = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

                $user->forceFill([
                    'verification_code' => $verificationCode,
                    'verification_code_expires_at' => now()->addMinutes(10),
                ])->save();

                event(new VerificationCodeRequested($user, null, $verificationCode));
            }

            return ['requires_verification' => true];
        }

        return $this->issueToken($user);
    }

    public function issueToken(User $user): array
    {
        if ($user->is_placeholder) {
            throw new AuthorizationException('Placeholder players cannot authenticate.');
        }
        $user->load(['player.country', 'organizer.country']);

        return [
            'user' => $user,
            'token' => $user->createToken('auth_token')->plainTextToken,
        ];
    }

    public function logout(User $user): void
    {
        $accessToken = $user->currentAccessToken();

        if ($accessToken && method_exists($accessToken, 'delete')) {
            $accessToken->delete();
        }
    }

    public function forgetPassword(array $data): void
    {
        DB::transaction(function () use ($data): void {
            $user = User::where('email', $data['email'])->where('type', 'user')->lockForUpdate()->first();
            if (! $user || $user->is_placeholder || PlaceholderEmail::isReserved($data['email'])) {
                return;
            }

            $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            ForgetPassword::updateOrCreate(
                ['email' => $user->email],
                ['user_id' => $user->id, 'code' => $code, 'expires_at' => now()->addMinutes(10)],
            );
            event(new ForgetPasswordRequested($user, $code));
        });
    }

    public function verifyForgetPassword(array $data): void
    {
        DB::transaction(function () use ($data) {
            $user = User::where('email', $data['email'])->where('type', 'user')->lockForUpdate()->first();
            $reset = ForgetPassword::where('email', $data['email'])
                ->where('user_id', $user?->id)
                ->lockForUpdate()
                ->first();

            if (
                !$reset
                || !$user
                || $user->is_placeholder
                || $reset->code !== $data['code']
                || !$reset->expires_at
                || $reset->expires_at->isPast()
            ) {
                throw ValidationException::withMessages([
                    'code' => 'The password reset code is invalid or has expired.',
                ]);
            }

            $user->forceFill([
                'password' => Hash::make($data['password']),
            ])->save();

            $reset->delete();
        });
    }
}
