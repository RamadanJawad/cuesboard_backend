<?php

namespace App\Services\Subscription;

use App\Models\AdminAudit;
use App\Models\Organizer\Organizer;
use App\Models\PackageRequest;
use App\Models\Subscription;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Services\Notifications\DatabaseNotificationService;
use App\Services\Organizer\OrganizerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionAssignmentService
{
    public function __construct(private readonly DatabaseNotificationService $notifications, private readonly OrganizerService $organizers) {}

    public function assign(User $target, int $packageId, User $admin, bool $replace = false, ?int $requestId = null, bool $requireActive = false): Subscription
    {
        return DB::transaction(function () use ($target, $packageId, $admin, $replace, $requestId, $requireActive) {
            $request = $requestId === null ? null : PackageRequest::query()->lockForUpdate()->findOrFail($requestId);
            if ($request && ($request->status !== 'pending' || $request->user_id !== $target->id)) {
                throw ValidationException::withMessages(['request' => 'This package request is no longer pending.']);
            }
            $user = User::query()->lockForUpdate()->findOrFail($target->id);
            if ($user->type !== 'user' || $user->status !== 'ACTIVE') {
                throw ValidationException::withMessages(['user' => 'The target must be an active user account.']);
            }
            $package = SubscriptionPackage::query()->lockForUpdate()->findOrFail($packageId);
            if ($requireActive && ! $package->is_active) {
                throw ValidationException::withMessages(['subscription_package_id' => 'Select an active package.']);
            }
            if ($package->number_of_competitions === null || $package->number_of_competitions < 1 || $package->max_players_per_competition === null || $package->max_players_per_competition < 1) {
                throw ValidationException::withMessages(['subscription_package_id' => 'Select a package with configured limits.']);
            }
            $organizer = $this->organizers->resolveIdentity($user);
            // Lock the organizer as well as the user, serializing against competition creation.
            $organizer = Organizer::query()->whereKey($organizer->id)->lockForUpdate()->firstOrFail();
            $existing = Subscription::query()->where('user_id', $user->id)->whereIn('status', ['active', 'trialing'])->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->lockForUpdate()->get();
            if ($existing->isNotEmpty() && !$replace) {
                throw ValidationException::withMessages(['replace_existing' => 'An effective subscription exists; explicitly request replacement.']);
            }
            foreach ($existing as $old) {
                $old->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
            }
            $start = now();
            $end = match ($package->duration_unit) {
                'day', 'days' => $start->copy()->addDays($package->duration_value),
                'week', 'weeks' => $start->copy()->addWeeks($package->duration_value),
                'month', 'months' => $start->copy()->addMonthsNoOverflow($package->duration_value),
                'year', 'years' => $start->copy()->addYearsNoOverflow($package->duration_value),
                default => throw ValidationException::withMessages(['subscription_package_id' => 'The package has an unsupported duration.']),
            };
            $subscription = Subscription::query()->create([
                'user_id' => $user->id, 'organizer_id' => $organizer->id, 'subscription_package_id' => $package->id,
                'status' => $package->is_trial ? 'trialing' : 'active', 'package_price' => $package->price,
                'number_of_competitions' => $package->number_of_competitions, 'max_players_per_competition' => $package->max_players_per_competition,
                'allow_multiple_scoreboard_devices' => $package->allow_multiple_scoreboard_devices,
                'is_set_score_after_match_completed' => $package->is_set_score_after_match_completed,
                'allow_use_customize_bracket_seed' => $package->allow_use_customize_bracket_seed,
                'number_of_used_competitions' => 0, 'started_at' => $start, 'expires_at' => $end,
            ]);
            if ($request) {
                $request->forceFill(['status' => 'approved', 'subscription_id' => $subscription->id, 'reviewed_by' => $admin->id, 'reviewed_at' => now()])->save();
            }
            AdminAudit::query()->create([
                'actor_user_id' => $admin->id, 'action' => 'subscription.assigned', 'target_type' => Subscription::class, 'target_id' => $subscription->id,
                'before_state' => ['replaced_subscription_ids' => $existing->modelKeys()],
                'after_state' => ['user_id' => $user->id, 'organizer_id' => $organizer->id, 'subscription_package_id' => $package->id, 'package_request_id' => $request?->id, 'number_of_competitions' => $subscription->number_of_competitions, 'max_players_per_competition' => $subscription->max_players_per_competition, 'allow_multiple_scoreboard_devices' => $subscription->allow_multiple_scoreboard_devices, 'is_set_score_after_match_completed' => $subscription->is_set_score_after_match_completed, 'allow_use_customize_bracket_seed' => $subscription->allow_use_customize_bracket_seed],
            ]);
            $this->notifications->dispatchSimple([$user], 'subscription.assigned', 'Package assigned', 'An administrator assigned you an organizer package.', 'تم تعيين باقة', 'قام المسؤول بتعيين باقة منظّم لك.', 'subscription', $subscription->id, 'subscription:'.$subscription->id.':assigned', $admin->id);
            return $subscription->load('package');
        }, 3);
    }
}
