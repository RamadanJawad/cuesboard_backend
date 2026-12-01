<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_impersonations', function (Blueprint $table) {
            $table->timestamp('session_expires_at')->nullable()->after('expires_at');
        });

        // Preserve the existing timeout for sessions created before this change.
        DB::table('admin_impersonations')
            ->whereNotNull('consumed_at')
            ->update(['session_expires_at' => DB::raw('expires_at')]);
    }

    public function down(): void
    {
        Schema::table('admin_impersonations', function (Blueprint $table) {
            $table->dropColumn('session_expires_at');
        });
    }
};
