<?php

namespace Database\Seeders;

use App\Models\AdminPermission;
use App\Support\AdminPermissionCatalog;
use Illuminate\Database\Seeder;

class AdminPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $rows = [];
        foreach (AdminPermissionCatalog::all() as $key => $permission) {
            $rows[] = [
                'key' => $key,
                'module' => $permission['module'],
                'label' => $permission['label'],
                'description' => $permission['description'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        AdminPermission::query()->upsert($rows, ['key'], ['module', 'label', 'description', 'updated_at']);
    }
}
