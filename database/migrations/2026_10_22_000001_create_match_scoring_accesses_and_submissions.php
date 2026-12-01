<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table): void {
            $table->unsignedBigInteger('score_revision')->default(0);
        });

        DB::table('matches')->orderBy('id')->chunkById(500, function ($matches): void {
            foreach ($matches as $match) {
                DB::table('matches')->where('id', $match->id)->update([
                    'score_revision' => (int) $match->player_1_score + (int) $match->player_2_score,
                ]);
            }
        });

        Schema::create('match_scoring_accesses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('match_id')->unique()->constrained('matches')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('match_scoring_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignId('match_scoring_access_id')->constrained('match_scoring_accesses')->restrictOnDelete();
            $table->string('idempotency_key', 100);
            $table->string('action_type', 40);
            $table->unsignedInteger('previous_player_1_score');
            $table->unsignedInteger('previous_player_2_score');
            $table->unsignedInteger('new_player_1_score');
            $table->unsignedInteger('new_player_2_score');
            $table->unsignedBigInteger('score_revision');
            $table->json('adjustments');
            $table->timestamp('created_at');

            $table->unique(['match_scoring_access_id', 'idempotency_key'], 'match_scoring_submission_idempotency_unique');
            $table->index(['match_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_scoring_submissions');
        Schema::dropIfExists('match_scoring_accesses');
        Schema::table('matches', function (Blueprint $table): void {
            $table->dropColumn('score_revision');
        });
    }
};
