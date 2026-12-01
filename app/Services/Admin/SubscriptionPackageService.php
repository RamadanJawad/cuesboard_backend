<?php

namespace App\Services\Admin;

use App\Models\AdminAudit;
use App\Models\SubscriptionPackage;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SubscriptionPackageService
{
    public function create(array $data, User $admin): SubscriptionPackage
    {
        return DB::transaction(function () use ($data, $admin): SubscriptionPackage {
            $package = SubscriptionPackage::query()->create($data + [
                'allow_multiple_scoreboard_devices' => false,
                'is_set_score_after_match_completed' => null,
                'allow_use_customize_bracket_seed' => null,
            ]);
            $this->audit($admin, 'subscription_package.created', $package, null, $this->snapshot($package));

            return $package;
        });
    }

    public function update(SubscriptionPackage $package, array $data, User $admin): SubscriptionPackage
    {
        return DB::transaction(function () use ($package, $data, $admin): SubscriptionPackage {
            $before = $this->snapshot($package);
            $package->fill($data)->save();
            $this->audit($admin, 'subscription_package.updated', $package, $before, $this->snapshot($package));

            return $package->refresh();
        });
    }

    public function setActive(SubscriptionPackage $package, bool $active, User $admin): SubscriptionPackage
    {
        return DB::transaction(function () use ($package, $active, $admin): SubscriptionPackage {
            $before = ['is_active' => $package->is_active];
            $package->forceFill(['is_active' => $active])->save();
            $this->audit($admin, $active ? 'subscription_package.activated' : 'subscription_package.deactivated', $package, $before, ['is_active' => $active]);

            return $package->refresh();
        });
    }

    /** Returns false when a future foreign-key reference prevents deletion. */
    public function delete(SubscriptionPackage $package, User $admin): bool
    {
        try {
            return DB::transaction(function () use ($package, $admin): bool {
                $before = $this->snapshot($package);
                $package->delete();
                $this->audit($admin, 'subscription_package.deleted', $package, $before, null);

                return true;
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23503'], true)) {
                return false;
            }

            throw $exception;
        }
    }

    private function snapshot(SubscriptionPackage $package): array
    {
        return $package->only([
            'group_key', 'name', 'description', 'price', 'duration_unit', 'duration_value',
            'number_of_competitions', 'max_players_per_competition',
            'allow_multiple_scoreboard_devices',
            'is_set_score_after_match_completed',
            'allow_use_customize_bracket_seed',
            'is_trial', 'is_active', 'sort_order',
        ]);
    }

    private function audit(User $admin, string $action, SubscriptionPackage $package, ?array $before, ?array $after): void
    {
        AdminAudit::query()->create([
            'actor_user_id' => $admin->id,
            'action' => $action,
            'target_type' => $package::class,
            'target_id' => $package->id,
            'before_state' => $before,
            'after_state' => $after,
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 2000),
        ]);
    }
}
