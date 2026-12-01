<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAudit;
use App\Models\AdminImpersonation;
use App\Models\Organizer\Organizer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AdminImpersonationController extends Controller
{
    public function begin(Request $request, Organizer $organizer)
    {
        abort_if($organizer->admin_blocked, 403, 'This Organizer is blocked.');
        $target = User::query()->whereKey($organizer->user_id)->firstOrFail();
        abort_if($target->type !== 'user' || $target->status !== 'ACTIVE', 403, 'This Organizer account is not eligible for impersonation.');

        $plainCode = Str::random(64);
        $handoff = AdminImpersonation::create([
            'admin_user_id' => $request->user()->id,
            'target_user_id' => $target->id,
            'target_organizer_id' => $organizer->id,
            'exchange_code_hash' => hash('sha256', $plainCode),
            'expires_at' => now()->addMinutes(2),
        ]);
        $this->audit($request, 'impersonation.started', $organizer, null, ['impersonation_id' => $handoff->id, 'target_user_id' => $target->id, 'expires_at' => $handoff->expires_at->toISOString()]);

        $frontendUrl = rtrim(config('services.organizer_frontend_url'), '/');
        $frontendOrigin = parse_url($frontendUrl, PHP_URL_SCHEME).'://'.parse_url($frontendUrl, PHP_URL_HOST)
            .(parse_url($frontendUrl, PHP_URL_PORT) ? ':'.parse_url($frontendUrl, PHP_URL_PORT) : '');

        return view('admin.impersonation.handoff', [
            'handoff' => $handoff,
            'code' => $plainCode,
            'organizer' => $organizer,
            'frontendUrl' => $frontendUrl,
            'frontendOrigin' => $frontendOrigin,
            'adminOrigin' => $request->getSchemeAndHttpHost(),
        ]);
    }

    public function exchange(Request $request)
    {
        try {
            $data = $request->validate(['code' => ['required', 'string', 'size:64']]);
            $result = DB::transaction(function () use ($request, $data) {
                $handoff = AdminImpersonation::query()
                    ->where('exchange_code_hash', hash('sha256', $data['code']))
                    ->lockForUpdate()->firstOrFail();

                abort_if($handoff->admin_user_id !== $request->user()->id, 403, 'This handoff belongs to a different Admin session.');
                abort_if($handoff->consumed_at || $handoff->revoked_at || $handoff->expires_at->isPast(), 410, 'This handoff has expired or was already used.');

                $target = User::query()->with('organizer')->lockForUpdate()->findOrFail($handoff->target_user_id);
                abort_if($target->type !== 'user' || $target->status !== 'ACTIVE' || ! $target->organizer || $target->organizer->admin_blocked, 403, 'This Organizer is no longer eligible for impersonation.');

                $token = $target->createToken('admin-impersonation-'.$handoff->id, ['admin-impersonation']);
                // expires_at bounds the one-time exchange code only. The Organizer
                // session itself remains active until explicitly exited or revoked.
                $handoff->forceFill([
                    'consumed_at' => now(),
                    'access_token_id' => $token->accessToken->id,
                    'session_expires_at' => null,
                ])->save();

                return [$handoff, $target, $token];
            }, 3);

            [$handoff, $target, $token] = $result;

            return response()->view('admin.impersonation.complete', [
                'accessToken' => $token->plainTextToken,
                'organizerName' => $target->organizer->name,
                'organizerId' => $target->organizer->id,
                'userId' => $target->id,
                'expiresAt' => null,
            ])->header('Cache-Control', 'no-store, private');
        } catch (\Throwable $exception) {
            report($exception);
            $status = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                ? $exception->getStatusCode()
                : ($exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException ? 404
                    : ($exception instanceof \Illuminate\Validation\ValidationException ? 422 : 500));

            return response()->view('admin.impersonation.exchange-error', ['status' => $status], $status)
                ->header('Cache-Control', 'no-store, private');
        }
    }

    public function exit(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        abort_unless(
            $token instanceof PersonalAccessToken
                && str_starts_with((string) $token->name, 'admin-impersonation-')
                && in_array('admin-impersonation', $token->abilities ?? [], true),
            403,
            'This is not an impersonation session.',
        );

        $handoff = AdminImpersonation::query()->where('access_token_id', $token->id)->firstOrFail();
        DB::transaction(function () use ($handoff, $token, $request) {
            $handoff->forceFill(['revoked_at' => now()])->save();
            $token->delete();
            $this->audit($request, 'impersonation.ended', $handoff->targetOrganizer, ['impersonation_id' => $handoff->id], ['ended_at' => now()->toISOString()], $handoff->admin_user_id);
        });

        return response()->json(['code' => 200, 'success' => 1, 'status' => 1, 'errors' => null, 'message' => 'Organizer mode ended.', 'data' => null]);
    }

    public function revoke(Request $request, AdminImpersonation $handoff)
    {
        abort_unless($handoff->admin_user_id === $request->user()->id, 404);
        $this->revokeSession($handoff);
        $this->audit($request, 'impersonation.revoked_by_admin', $handoff->targetOrganizer, ['impersonation_id' => $handoff->id], ['revoked_at' => now()->toISOString()]);
        return back()->with('success', 'Organizer session revoked.');
    }

    private function revokeSession(AdminImpersonation $handoff): void
    {
        if ($handoff->access_token_id) {
            DB::table('personal_access_tokens')->where('id', $handoff->access_token_id)->delete();
        }
        $handoff->forceFill(['revoked_at' => now()])->save();
    }

    private function audit(Request $request, string $action, $target, ?array $before, ?array $after, ?int $actorId = null): void
    {
        AdminAudit::create([
            'actor_user_id' => $actorId ?? $request->user()->id,
            'action' => $action,
            'target_type' => $target::class,
            'target_id' => $target->getKey(),
            'before_state' => $before,
            'after_state' => $after,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
        ]);
    }
}
