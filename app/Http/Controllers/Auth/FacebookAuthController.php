<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Mail\VerificationCodeMail;
use App\Models\User;
use App\Services\AuthService;
use App\Support\PlaceholderEmail;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Response;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class FacebookAuthController extends Controller
{
    private function configured(): bool
    {
        $facebook = config('services.facebook');
        $frontend = parse_url((string) config('services.frontend_url'));
        $callback = parse_url((string) ($facebook['redirect'] ?? ''));
        if (! is_array($frontend) || ! is_array($callback) || empty($facebook['client_id']) || empty($facebook['client_secret'])
            || empty($frontend['host']) || empty($callback['host'])
            || isset($frontend['user']) || isset($frontend['pass']) || isset($frontend['query']) || isset($frontend['fragment'])
            || ! in_array($frontend['scheme'] ?? '', ['http', 'https'], true)
            || ! in_array($callback['scheme'] ?? '', ['http', 'https'], true)) {
            return false;
        }

        return ! app()->environment('production') || (
            rtrim((string) config('services.frontend_url'), '/') === 'https://cuesboard.com'
            && $facebook['redirect'] === 'https://backend.cuesboard.com/auth/facebook/callback'
        );
    }

    public function redirect()
    {
        if (! $this->configured()) {
            return Response::errorResponse('Facebook sign-in is unavailable.', null, 503);
        }

        return Socialite::driver('facebook')->setScopes(['public_profile', 'email'])->redirect();
    }

    public function callback(Request $request)
    {
        if (! $this->configured()) {
            return Response::errorResponse('Facebook sign-in is unavailable.', null, 503);
        }

        try {
            if ($request->has('error')) {
                $state = $request->session()->pull('state');
                if (! is_string($state) || ! is_string($request->input('state')) || ! hash_equals($state, $request->input('state'))) {
                    return $this->frontend(['error' => 'invalid_state']);
                }

                return $this->frontend(['error' => 'consent_denied']);
            }
            $identity = Socialite::driver('facebook')->fields(['id', 'name', 'email'])->user();
            $id = $identity->getId();
            if (! is_string($id) || $id === '' || strlen($id) > 191) {
                return $this->frontend(['error' => 'invalid_identity']);
            }
            $user = User::withTrashed()->where('provider_name', 'facebook')->where('provider_id', $id)->first();
            if ($user) {
                if ($user->trashed() || $user->is_placeholder || $user->status !== 'ACTIVE' || $user->type !== 'user' || ! $user->email_verified_at) {
                    return $this->frontend(['error' => 'account_unavailable']);
                }
                $code = bin2hex(random_bytes(32));
                DB::table('oauth_handoffs')->where('expires_at', '<=', now())->delete();
                DB::table('oauth_handoffs')->insert([
                    'user_id' => $user->id, 'code_hash' => hash('sha256', $code),
                    'expires_at' => now()->addMinutes(2), 'created_at' => now(), 'updated_at' => now(),
                ]);

                return $this->frontend(['code' => $code]);
            }
            $name = $identity->getName();
            if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 255) {
                return $this->frontend(['error' => 'name_required']);
            }
            $email = $identity->getEmail();
            $email = is_string($email) && strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
            if ($email && PlaceholderEmail::isReserved($email)) {
                return $this->frontend(['error' => 'account_unavailable']);
            }
            $conflict = $email && User::withTrashed()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists();
            $code = bin2hex(random_bytes(32));
            $otp = $email && ! $conflict ? str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT) : null;
            DB::table('facebook_registration_attempts')->where('expires_at', '<=', now())->delete();
            DB::table('facebook_registration_attempts')->insert([
                'code_hash' => hash('sha256', $code), 'provider_id' => $id, 'name' => trim($name),
                'email' => $email, 'verification_hash' => $otp ? $this->verificationHash($code, $otp) : null,
                'verification_sends' => $otp ? 1 : 0,
                'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now(),
            ]);

            if ($conflict) {
                return $this->frontend(['link' => $code]);
            }
            if ($otp) {
                try {
                    Mail::to($email)->queue(new VerificationCodeMail($otp, false));
                } catch (Throwable $exception) {
                    DB::table('facebook_registration_attempts')->where('code_hash', hash('sha256', $code))->delete();
                    throw $exception;
                }

                return $this->frontend(['verify' => $code]);
            }

            return $this->frontend(['complete' => $code]);
        } catch (InvalidStateException) {
            return $this->frontend(['error' => 'invalid_state']);
        } catch (Throwable) {
            return $this->frontend(['error' => 'provider_unavailable']);
        }
    }

    public function complete(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', 'not_regex:/@placeholder\\.cuearena\\.invalid$/i'],
        ]);
        $otp = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $result = DB::transaction(function () use ($data, $otp) {
            $attempt = DB::table('facebook_registration_attempts')->where('code_hash', hash('sha256', $data['code']))->lockForUpdate()->first();
            if (! $attempt || now()->greaterThanOrEqualTo($attempt->expires_at) || $attempt->verification_sends >= 5) {
                return ['status' => 'invalid'];
            }
            $email = $data['email'] ?? $attempt->email;
            if (! $email) {
                return ['status' => 'email_required'];
            }
            if (PlaceholderEmail::isReserved($email)) {
                return ['status' => 'invalid'];
            }
            if (User::withTrashed()->where('provider_name', 'facebook')->where('provider_id', $attempt->provider_id)->exists()) {
                return ['status' => 'conflict'];
            }
            if (User::withTrashed()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists()) {
                // Preserve the attempt for explicit linking after authenticating the existing account.
                DB::table('facebook_registration_attempts')->where('id', $attempt->id)->update([
                    'email' => $email, 'verification_hash' => null, 'updated_at' => now(),
                ]);
                return ['status' => 'conflict'];
            }
            DB::table('facebook_registration_attempts')->where('id', $attempt->id)->update([
                'email' => $email, 'verification_hash' => $this->verificationHash($data['code'], $otp),
                'verification_sends' => $attempt->verification_sends + 1, 'failed_attempts' => 0, 'updated_at' => now(),
            ]);

            return ['status' => 'ok', 'email' => $email];
        });
        if ($result['status'] !== 'ok') {
            $reason = match ($result['status']) {
                'conflict' => 'email_conflict', 'email_required' => 'email_required', default => 'invalid_code',
            };
            return Response::errorResponse('Unable to send a verification code.', ['reason' => $reason], 422);
        }
        Mail::to($result['email'])->queue(new VerificationCodeMail($otp, false));

        return Response::successResponse(['requires_verification' => true], 'Verification code sent.')->header('Cache-Control', 'no-store');
    }

    public function verify(Request $request, AuthService $auth)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'verification_code' => ['required', 'string', 'regex:/\A[0-9]{4}\z/'],
        ]);
        try {
            $result = DB::transaction(function () use ($data, $auth) {
                $attempt = DB::table('facebook_registration_attempts')->where('code_hash', hash('sha256', $data['code']))->lockForUpdate()->first();
                if (! $attempt || now()->greaterThanOrEqualTo($attempt->expires_at) || ! $attempt->email || ! $attempt->verification_hash || $attempt->failed_attempts >= 5) {
                    return null;
                }
                if (! hash_equals($attempt->verification_hash, $this->verificationHash($data['code'], $data['verification_code']))) {
                    DB::table('facebook_registration_attempts')->where('id', $attempt->id)->increment('failed_attempts');
                    return null;
                }
                if (User::withTrashed()->where('provider_name', 'facebook')->where('provider_id', $attempt->provider_id)->exists()
                    || User::withTrashed()->whereRaw('LOWER(email) = ?', [mb_strtolower($attempt->email)])->exists()) {
                    return null;
                }
                $user = User::forceCreate([
                    'name' => $attempt->name, 'email' => $attempt->email, 'email_verified_at' => now(), 'password' => null,
                    'type' => 'user', 'status' => 'ACTIVE', 'provider_name' => 'facebook', 'provider_id' => $attempt->provider_id,
                ]);
                DB::table('facebook_registration_attempts')->where('id', $attempt->id)->delete();

                return $auth->issueToken($user);
            });
        } catch (QueryException) {
            // A concurrent registration may have claimed this identity or email.
            $result = null;
        }
        if (! $result) {
            return Response::errorResponse('The registration or verification code is invalid or expired, or the account already exists.', null, 422);
        }

        return $this->loginResponse($result);
    }

    public function link(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/']]);
        $token = $request->user()->currentAccessToken();
        abort_if($request->user()->is_placeholder, 403, 'Placeholder players cannot link social accounts.');
        if ($token instanceof PersonalAccessToken && str_starts_with((string) $token->name, 'admin-impersonation-')) {
            return Response::errorResponse('This session cannot link accounts.', null, 403);
        }

        try {
            $linked = DB::transaction(function () use ($data, $request) {
                $attempt = DB::table('facebook_registration_attempts')->where('code_hash', hash('sha256', $data['code']))->lockForUpdate()->first();
                if (! $attempt || ! $attempt->email || now()->greaterThanOrEqualTo($attempt->expires_at)) {
                    return false;
                }
                $user = User::whereKey($request->user()->id)->lockForUpdate()->first();
                if (! $user || $user->is_placeholder || $user->status !== 'ACTIVE' || $user->type !== 'user' || ! $user->email_verified_at
                    || ! is_string($user->email) || mb_strtolower($user->email) !== mb_strtolower($attempt->email)
                    || $user->provider_name !== null || $user->provider_id !== null
                    || User::withTrashed()->where('provider_name', 'facebook')->where('provider_id', $attempt->provider_id)->exists()) {
                    return false;
                }
                $user->forceFill(['provider_name' => 'facebook', 'provider_id' => $attempt->provider_id])->save();
                DB::table('facebook_registration_attempts')->where('id', $attempt->id)->delete();

                return true;
            });
        } catch (QueryException) {
            $linked = false;
        }

        if (! $linked) {
            return Response::errorResponse('Unable to link this Facebook account. Sign in to the matching account or contact support.', null, 422);
        }

        return Response::successResponse(['linked' => true], 'Facebook account linked.')->header('Cache-Control', 'no-store');
    }

    public function exchange(Request $request, AuthService $auth)
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/']]);
        $result = DB::transaction(function () use ($data, $auth) {
            $handoff = DB::table('oauth_handoffs')->where('code_hash', hash('sha256', $data['code']))
                ->whereExists(function ($query) {
                    $query->selectRaw('1')->from('users')->whereColumn('users.id', 'oauth_handoffs.user_id')
                        ->where('users.provider_name', 'facebook');
                })->lockForUpdate()->first();
            if (! $handoff) {
                return null;
            }
            DB::table('oauth_handoffs')->where('id', $handoff->id)->delete();
            $user = User::whereKey($handoff->user_id)->lockForUpdate()->first();
            if (now()->greaterThanOrEqualTo($handoff->expires_at) || ! $user || $user->provider_name !== 'facebook'
                || $user->is_placeholder || $user->status !== 'ACTIVE' || $user->type !== 'user' || ! $user->email_verified_at) {
                return null;
            }

            return $auth->issueToken($user);
        });
        if (! $result) {
            return Response::errorResponse('The sign-in code is invalid or expired.', null, 422);
        }

        return $this->loginResponse($result);
    }

    private function verificationHash(string $code, string $otp): string
    {
        return hash_hmac('sha256', $code.':'.$otp, config('app.key'));
    }

    private function loginResponse(array $result)
    {
        return Response::successResponse([
            'user' => (new UserResource($result['user']))->resolve(),
            'token' => $result['token'], 'token_type' => 'Bearer',
        ], 'Login successful')->header('Cache-Control', 'no-store');
    }

    private function frontend(array $fragment)
    {
        return redirect()->away(rtrim(config('services.frontend_url'), '/').'/auth/facebook/callback#'.http_build_query($fragment))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
