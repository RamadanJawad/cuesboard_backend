<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->string('quote', 500)->nullable()->after('bio');
            if (! Schema::hasColumn('players', 'disciplines')) {
                $table->text('disciplines')->nullable()->after('quote');
            }
            $table->timestamp('verified_at')->nullable()->after('quote');
            $table->foreignId('verified_by')->nullable()->after('verified_at')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('unverified_at')->nullable()->after('verified_by');
            $table->foreignId('unverified_by')->nullable()->after('unverified_at')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('competition_registrations', function (Blueprint $table) {
            $table->index(['user_id', 'status', 'competition_id'], 'comp_reg_user_status_comp_idx');
        });

    }

    public function down(): void
    {
        // These tables were originally created by this combined migration.
        // Keep the cleanup so developers can roll back an already-applied copy
        // before applying the new per-table migrations.
        Schema::dropIfExists('match_shots');
        Schema::dropIfExists('match_details');
        Schema::dropIfExists('matches');

        // Preserve selected options when developers roll back this migration to re-run it.
        if (Schema::hasTable('player_discipline') && Schema::hasTable('disciplines')) {
            if (! Schema::hasColumn('players', 'disciplines')) {
                Schema::table('players', function (Blueprint $table) {
                    $table->text('disciplines')->nullable()->after('bio');
                });
            }

            $selected = DB::table('player_discipline')
                ->orderBy('player_id')
                ->orderBy('discipline_id')
                ->get(['player_id', 'discipline_id'])
                ->groupBy('player_id');

            foreach ($selected as $playerId => $rows) {
                DB::table('players')->where('id', $playerId)->update([
                    'disciplines' => json_encode($rows->pluck('discipline_id')->values()->all()),
                ]);
            }
        }

        Schema::table('players', function (Blueprint $table) {
            $table->dropForeign(['verified_by']);
            $table->dropForeign(['unverified_by']);
            $table->dropColumn(['verified_by', 'verified_at', 'unverified_by', 'unverified_at', 'quote']);
        });

        Schema::table('competition_registrations', function (Blueprint $table) {
            $table->dropIndex('comp_reg_user_status_comp_idx');
        });

        Schema::dropIfExists('player_discipline');
        Schema::dropIfExists('disciplines');
    }
};
