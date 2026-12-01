<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\AdminAudit;
use App\Models\AdminImpersonation;
use App\Models\Organizer\Organizer;
use App\Services\Admin\AdminImpersonationAccessPolicy;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $accountStatus = $user?->status ?? $user?->fresh()?->status;
        abort_unless($user && $accountStatus === 'ACTIVE' && !$user->is_placeholder, 403, 'This account is blocked or inactive.');

        $path = ltrim($request->path(), '/');
        $token = $user->currentAccessToken();
        // Sanctum treats the default '*' ability as matching every ability.
        // Only tokens explicitly issued by the Admin handoff are impersonation tokens.
        $impersonationToken = $token instanceof PersonalAccessToken
            && str_starts_with((string) $token->name, 'admin-impersonation-')
            && in_array('admin-impersonation', $token->abilities ?? [], true);
        $impersonation = null;
        if ($impersonationToken) {
            $impersonation = AdminImpersonation::query()
                ->where('access_token_id', $token->id)
                ->where('target_user_id', $user->id)
                ->whereHas('admin', fn ($query) => $query->where('type', 'admin')->where('status', 'ACTIVE'))
                ->whereHas('targetOrganizer', fn ($query) => $query->where('user_id', $user->id))
                ->whereNull('revoked_at')
                ->whereNotNull('consumed_at')
                ->where(fn ($query) => $query
                    ->whereNull('session_expires_at')
                    ->orWhere('session_expires_at', '>', now()))
                ->first();
            abort_unless($impersonation, 403, 'This Admin Organizer session has ended or been revoked.');

            abort_unless(
                app(AdminImpersonationAccessPolicy::class)->allows($request),
                403,
                'This temporary Admin session cannot access that operation.',
            );
        }

        $isImpersonatedOrganizerPaymentProofRead = $impersonation
            && app(AdminImpersonationAccessPolicy::class)->isOrganizerPaymentProofRead($request);

        $isOrganizerAction = str_starts_with($path, 'api/organizer/')
            || $path === 'api/organizer-profile'
            || str_starts_with($path, 'api/venues')
            || ((str_starts_with($path, 'api/competitions') || str_starts_with($path, 'api/competition/')) && ! $request->isMethod('GET'))
            || $isImpersonatedOrganizerPaymentProofRead;
        $isPlayerAction = str_starts_with($path, 'api/me/')
            || $path === 'api/player-profile'
            || (str_starts_with($path, 'api/competitions/') && str_ends_with($path, '/registrations'))
            || (str_starts_with($path, 'api/registrations/') && ! str_starts_with($path, 'api/organizer/') && ! $isImpersonatedOrganizerPaymentProofRead);

        if ($isOrganizerAction && $user->organizer()->value('admin_blocked')) {
            abort(403, 'Organizer management access is blocked.');
        }

        if ($isOrganizerAction && $path !== 'api/organizer-profile' && !$user->organizer_profile_complete) {
            $organizer = $user->organizer;
            if ($organizer && (!$organizer->country_id || !$organizer->name || !$organizer->email || !$organizer->phone || !$organizer->getRawOriginal('logo') || !$organizer->established_at)) {
                abort(403, 'Complete your organizer profile before using the organizer workspace.');
            }
        }

        if ($isPlayerAction && $user->player()->value('admin_blocked')) {
            abort(403, 'Player access is blocked.');
        }

        $response = $next($request);

        if ($impersonationToken && $path !== 'api/admin/impersonation/exit' && $request->isMethodSafe() === false && $response->getStatusCode() < 400) {
            $route = $request->route();
            $parameters = $route?->parameters() ?? [];
            $target = collect($parameters)->reverse()->first(fn ($value) => $value instanceof Model);
            $resourceId = $target?->getKey();
            if ($resourceId === null) {
                $resourceId = collect($parameters)->reverse()->first(fn ($value) => is_numeric($value));
            }
            if ($resourceId === null && method_exists($response, 'getData')) {
                $responseData = $response->getData(true);
                $resourceId = data_get($responseData, 'data.id')
                    ?? data_get($responseData, 'data.competition_id')
                    ?? data_get($responseData, 'data.venue_id')
                    ?? data_get($responseData, 'data.registration_id')
                    ?? data_get($responseData, 'data.article_id')
                    ?? data_get($responseData, 'data.match_id');
            }
            $controllerClass = $route?->getControllerClass();
            $resourceType = $target?->getMorphClass()
                ?? ($controllerClass ? $controllerClass : 'organizer_api_operation');
            $routeAction = $route?->getName() ?? $route?->getActionMethod() ?? 'organizer_api_operation';
            $routeParameters = collect($parameters)->map(fn ($value) => $value instanceof Model ? $value->getKey() : $value)->all();
            AdminAudit::create([
                'actor_user_id' => $impersonation->admin_user_id,
                'action' => mb_substr('impersonation.api.'.strtolower($request->method()).'.'.$routeAction, 0, 80),
                'target_type' => mb_substr($resourceType, 0, 120),
                'target_id' => is_numeric($resourceId) ? (int) $resourceId : null,
                'after_state' => [
                    'impersonation_id' => $impersonation->getKey(),
                    'impersonated_organizer_id' => $impersonation->target_organizer_id,
                    'method' => strtoupper($request->method()),
                    'path' => $path,
                    'controller' => $controllerClass,
                    'route_parameters' => $routeParameters,
                    'input_fields' => array_slice(array_keys($request->except(['_token'])), 0, 30),
                    'http_status' => $response->getStatusCode(),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);
        }

        return $response;
    }
}
