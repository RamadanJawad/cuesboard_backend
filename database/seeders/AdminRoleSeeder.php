<?php

namespace Database\Seeders;

use App\Models\AdminPermission;
use App\Models\AdminRole;
use App\Support\AdminPermissionCatalog;
use Illuminate\Database\Seeder;

class AdminRoleSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AdminPermissionSeeder::class);

        $catalog  = AdminPermissionCatalog::all();
        $all      = array_keys($catalog);
        $readOnly = array_values(array_filter($all, fn(string $key) => str_ends_with($key, '.view') && $key !== 'package_requests.view'));
        $roles    = [
            'content-manager'     => ['Content Manager', 'Editorial review and category management.', [
                'dashboard.view', 'content.view', 'content.articles.moderate', 'content.articles.feature', 'content.articles.delete',
                'content.categories.create', 'content.categories.update', 'content.categories.delete',
            ]],
            'competition-manager' => ['Competition Manager', 'Read-only competition and organizer oversight.', [
                'dashboard.view', 'competitions.view', 'organizers.view',
            ]],
            'support-staff'       => ['Support Staff', 'Read-only access to account and competition support information.', [
                'dashboard.view', 'users.view', 'players.view', 'organizers.view', 'competitions.view', 'subscriptions.view',
            ]],
            'viewer'              => ['Viewer', 'Read-only access to available Admin modules.', $readOnly],
        ];

        foreach ($roles as $slug => [$name, $description, $keys]) {
            $role = AdminRole::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'is_system' => true],
            );
            $ids  = AdminPermission::query()->whereIn('key', $keys)->pluck('id')->all();
            // Add new defaults without erasing intentional assignments made after setup.
            $role->permissions()->syncWithoutDetaching($ids);
        }

        // Legacy `admin` and `super-admin` role rows and assignments are left untouched.
    }
}
