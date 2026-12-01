<?php

use App\Support\AdminPermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('package_requests', function (Blueprint $table) {
            $table->text('rejection_reason')->nullable();
            $table->json('package_snapshot')->nullable();
        });
        foreach (['package_requests.view', 'package_requests.update'] as $key) {
            $permission = AdminPermissionCatalog::all()[$key];
            DB::table('admin_permissions')->insertOrIgnore(['key' => $key, ...$permission, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('package_requests', fn (Blueprint $table) => $table->dropColumn(['rejection_reason', 'package_snapshot']));
        // Keep permission records and role assignments intact on rollback.
    }
};
