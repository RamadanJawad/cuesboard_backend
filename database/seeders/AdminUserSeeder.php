<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $isLocal = app()->environment(['local', 'testing']);
        $email = env('ADMIN_EMAIL', $isLocal ? 'admin@cuearena.test' : null);
        $password = env('ADMIN_PASSWORD', $isLocal ? 'CueArenaAdmin123!' : null);

        if (! $email || ! $password) {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD before seeding an Admin user outside local/testing.');
        }

        $admin = User::query()->firstOrNew(['email' => $email]);
        if ($admin->exists && $admin->type !== 'admin') {
            throw new RuntimeException('The configured ADMIN_EMAIL already belongs to a non-Admin account; refusing to change its account type.');
        }
        $admin->name = env('ADMIN_NAME', 'CueBoard Admin');
        $admin->type = 'admin';
        $admin->status = 'ACTIVE';
        $admin->email_verified_at ??= now();

        if (! $admin->exists || env('ADMIN_PASSWORD') || $isLocal) {
            $admin->password = $password;
        }

        $admin->save();

        // Active Admin accounts have full Admin access from their account type; no role is required.
    }
}
