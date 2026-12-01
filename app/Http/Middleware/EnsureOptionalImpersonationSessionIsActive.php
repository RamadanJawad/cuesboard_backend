<?php

namespace App\Http\Middleware;

use App\Models\AdminImpersonation;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public Competition reads may optionally use a Sanctum token to reveal
 * Organizer-owned private details. Keep ordinary anonymous/public reads open,
 * while enforcing the lifecycle of a token created by Admin handoff.
 */
class EnsureOptionalImpersonationSessionIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');
        $token = $user?->currentAccessToken();

        $isImpersonationToken = $token instanceof PersonalAccessToken
            && str_starts_with((string) $token->name, 'admin-impersonation-')
            && in_array('admin-impersonation', $token->abilities ?? [], true);

        if ($isImpersonationToken) {
            $activeSession = AdminImpersonation::query()
                ->where('access_token_id', $token->id)
                ->where('target_user_id', $user->id)
                ->whereHas('admin', fn ($query) => $query->where('type', 'admin')->where('status', 'ACTIVE'))
                ->whereHas('targetOrganizer', fn ($query) => $query
                    ->where('user_id', $user->id)
                    ->where('admin_blocked', false))
                ->whereNull('revoked_at')
                ->whereNotNull('consumed_at')
                ->where(fn ($query) => $query
                    ->whereNull('session_expires_at')
                    ->orWhere('session_expires_at', '>', now()))
                ->exists();

            abort_unless(
                $user->status === 'ACTIVE' && $activeSession,
                403,
                'This Admin Organizer session has ended or been revoked.',
            );
        }

        return $next($request);
    }
}
