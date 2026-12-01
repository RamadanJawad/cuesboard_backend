<?php

namespace App\Console\Commands;

use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Console\Command;

class AssignAdminRole extends Command
{
    protected $signature = 'admin:assign-role {email} {role}';
    protected $description = 'Assign a CueBoard Management role to an existing active Management account';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        if (! $user || $user->type !== 'management' || $user->status !== 'ACTIVE') {
            $this->components->error('The email must belong to an existing active Management account.');
            return self::FAILURE;
        }

        $role = AdminRole::query()->where('slug', $this->argument('role'))->first();
        if (! $role) {
            $this->components->error('Role not found. Seed the Admin RBAC catalog and default roles first.');
            return self::FAILURE;
        }

        if (in_array($role->slug, ['admin', 'super-admin'], true)) {
            $this->components->error('Legacy Admin roles cannot be assigned to Management accounts.');
            return self::FAILURE;
        }

        $user->adminRoles()->syncWithoutDetaching([$role->id]);
        $this->components->info("Assigned {$role->name} to {$user->email}.");
        return self::SUCCESS;
    }
}
