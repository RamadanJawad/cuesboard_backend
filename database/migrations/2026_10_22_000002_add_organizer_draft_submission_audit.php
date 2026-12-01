<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_scoring_submissions', function (Blueprint $table): void {
            $table->foreignId('actor_user_id')->nullable()->after('match_scoring_access_id')->constrained('users')->nullOnDelete();
            $table->string('idempotency_scope', 100)->nullable()->after('actor_user_id');
        });

        DB::table('match_scoring_submissions')->orderBy('id')->chunkById(500, function ($submissions): void {
            foreach ($submissions as $submission) {
                DB::table('match_scoring_submissions')->where('id', $submission->id)->update([
                    'idempotency_scope' => 'access:'.$submission->match_scoring_access_id,
                ]);
            }
        });

        Schema::table('match_scoring_submissions', function (Blueprint $table): void {
            $table->foreignId('match_scoring_access_id')->nullable()->change();
            $table->string('idempotency_scope', 100)->nullable(false)->change();
            $table->unique(['idempotency_scope', 'idempotency_key'], 'match_scoring_submission_scope_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('match_scoring_submissions', function (Blueprint $table): void {
            $table->dropUnique('match_scoring_submission_scope_idempotency_unique');
            $table->dropConstrainedForeignId('actor_user_id');
            $table->dropColumn('idempotency_scope');
        });
    }
};
