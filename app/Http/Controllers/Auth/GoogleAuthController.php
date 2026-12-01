<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use App\Support\PlaceholderEmail;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

class GoogleAuthController extends Controller
{
    private function configured(): bool
    {
        $google = config('services.google');
        $frontend = parse_url((string) config('services.frontend_url'));
        $callback = parse_url((string) ($google['redirect'] ?? ''));
        if (! is_array($frontend) || ! is_array($callback) || empty($google['client_id']) || empty($google['client_secret'])
            || empty($frontend['host']) || empty($callback['host'])
            || isset($frontend['user']) || isset($frontend['pass']) || isset($frontend['query']) || isset($frontend['fragment'])
            || ! in_array($frontend['scheme'] ?? '', ['http', 'https'], true)
            || ! in_array($callback['scheme'] ?? '', ['http', 'https'], true)) {
            return false;
        }

        return ! app()->environment('production') || (
            rtrim((string) config('services.frontend_url'), '/') === 'https://cuesboard.com'
            && $google['redirect'] === 'https://backend.cuesboard.com/auth/google/callback'
        );
    }

    public function redirect()
    {
        if (! $this->configured()) {
            return Response::errorResponse('Google sign-in is unavailable.', null, 503);
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request)
    {
        if (! $this->configured()) {
            return Response::errorResponse('Google sign-in is unavailable.', null, 503);
        }

        try {
            if ($request->has('error')) {
                $state = $request->session()->pull('state');
                if (! is_string($state) || ! is_string($request->input('state')) || ! hash_equals($state, $request->input('state'))) {
                    return $this->frontend('invalid_state');
                }

                return $this->frontend('consent_denied');
            }
            $identity = Socialite::driver('google')->user();
            $id = $identity->getId();
            if (! is_string($id) || $id === '' || strlen($id) > 191) {
                return $this->frontend('invalid_identity');
            }

            $user = User::withTrashed()->where('provider_name', 'google')->where('provider_id', $id)->first();
            if (! $user) {
                $email = $identity->getEmail();
                $name = $identity->getName();
                if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255
                    || ($identity->user['email_verified'] ?? null) !== true) {
                    return $this->frontend('verified_email_required');
                }
                if (PlaceholderEmail::isReserved($email)) {
                    return $this->frontend('account_unavailable');
                }
                try {
                    $user = DB::transaction(function () use ($email, $name, $id, $identity) {
                        $existing = User::withTrashed()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                            ->orderByRaw('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END')->lockForUpdate()->first();
                        if ($existing) {
                            $domain = strtolower(substr(strrchr($email, '@'), 1));
                            $hostedDomain = $identity->user['hd'] ?? null;
                            $googleAuthoritative = $domain === 'gmail.com'
                                || (is_string($hostedDomain) && $hostedDomain !== '' && strcasecmp($hostedDomain, $domain) === 0);
                            if (! $googleAuthoritative || $existing->trashed() || $existing->is_placeholder || $existing->status !== 'ACTIVE'
                                || $existing->type !== 'user' || ! $existing->email_verified_at) {
                                return null;
                            }
                            if ($existing->provider_name === 'google' && $existing->provider_id === $id) {
                                return $existing;
                            }
                            if ($existing->provider_name !== null || $existing->provider_id !== null) {
                                return null;
                            }
                            $existing->forceFill(['provider_name' => 'google', 'provider_id' => $id])->save();

                            return $existing;
                        }
                        if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 255) {
                            return 'name_required';
                        }

                        return User::forceCreate([
                            'name' => trim($name), 'email' => $email, 'email_verified_at' => now(),
                            'password' => null, 'type' => 'user', 'status' => 'ACTIVE',
                            'provider_name' => 'google', 'provider_id' => $id,
                        ]);
                    }, 3);
                } catch (QueryException $exception) {
                    // A competing callback may have linked this identity or claimed the email.
                    $user = User::withTrashed()->where('provider_name', 'google')->where('provider_id', $id)->first();
                    if ($user && mb_strtolower($user->email) !== mb_strtolower($email)) {
                        return $this->frontend('email_conflict');
                    }
                    if (! $user) {
                        if (User::withTrashed()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists()) {
                            return $this->frontend('email_conflict');
                        }
                        throw $exception;
                    }
                }
                if ($user === 'name_required') {
                    return $this->frontend('name_required');
                }
                if (! $user) {
                    return $this->frontend('email_conflict');
                }
            }
            if ($user->trashed() || $user->is_placeholder || $user->status !== 'ACTIVE' || $user->type !== 'user' || ! $user->email_verified_at) {
                return $this->frontend('account_unavailable');
            }
            $code = bin2hex(random_bytes(32));
            DB::table('oauth_handoffs')->where('expires_at', '<=', now())->delete();
            DB::table('oauth_handoffs')->insert([
                'user_id' => $user->id, 'code_hash' => hash('sha256', $code),
                'expires_at' => now()->addMinutes(2), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $this->frontend(null, $code);
        } catch (InvalidStateException) {
            return $this->frontend('invalid_state');
        } catch (Throwable) {
            return $this->frontend('provider_unavailable');
        }
    }

    public function exchange(Request $request, AuthService $auth)
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/\\A[a-f0-9]{64}\\z/']]);
        $result = DB::transaction(function () use ($data, $auth) {
            $handoff = DB::table('oauth_handoffs')->where('code_hash', hash('sha256', $data['code']))->whereExists(function ($query) {
                $query->selectRaw('1')->from('users')->whereColumn('users.id', 'oauth_handoffs.user_id')
                    ->where('users.provider_name', 'google');
            })->lockForUpdate()->first();
            if (! $handoff) {
                return null;
            }
            DB::table('oauth_handoffs')->where('id', $handoff->id)->delete();
            $user = User::whereKey($handoff->user_id)->lockForUpdate()->first();
            if (now()->greaterThanOrEqualTo($handoff->expires_at) || ! $user || $user->status !== 'ACTIVE'
                || $user->is_placeholder || $user->type !== 'user' || ! $user->email_verified_at) {
                return null;
            }

            return $auth->issueToken($user);
        });
        if (! $result) {
            return Response::errorResponse('The sign-in code is invalid or expired.', null, 422);
        }

        return Response::successResponse([
            'user' => (new UserResource($result['user']))->resolve(),
            'token' => $result['token'], 'token_type' => 'Bearer',
        ], 'Login successful')->header('Cache-Control', 'no-store');
    }

    private function frontend(?string $error = null, ?string $code = null)
    {
        $fragment = http_build_query($error ? ['error' => $error] : ['code' => $code]);

        return redirect()->away(rtrim(config('services.frontend_url'), '/').'/auth/google/callback#'.$fragment)
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
