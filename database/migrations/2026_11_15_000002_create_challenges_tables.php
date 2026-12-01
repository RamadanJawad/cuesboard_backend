<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('challenges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('player_1_id')->constrained('players')->restrictOnDelete();
            $table->foreignId('player_2_id')->constrained('players')->restrictOnDelete();
            $table->string('discipline', 120);
            $table->enum('win_condition_type', ['best_of', 'race_to']);
            $table->unsignedInteger('best_of')->nullable();
            $table->unsignedInteger('race_to')->nullable();
            $table->string('break_format', 32);
            $table->json('scoring_options')->nullable();
            $table->enum('challenge_statuses', ['in_progress', 'completed', 'cancelled'])->default('in_progress');
            $table->unsignedInteger('player_1_score')->default(0);
            $table->unsignedInteger('player_2_score')->default(0);
            $table->unsignedInteger('score_revision')->default(0);
            $table->foreignId('winner_id')->nullable()->constrained('players')->restrictOnDelete();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['challenge_statuses', 'created_at'], 'challenges_status_created_index');
            $table->index(['discipline', 'challenge_statuses'], 'challenges_discipline_status_index');
            $table->index(['player_1_id', 'challenge_statuses'], 'challenges_player1_status_index');
            $table->index(['player_2_id', 'challenge_statuses'], 'challenges_player2_status_index');
            $table->index(['creator_user_id', 'created_at'], 'challenges_creator_created_index');
        });

        Schema::create('challenges_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('challenge_id')->constrained('challenges')->cascadeOnDelete();
            $table->unsignedBigInteger('unit_number');
            $table->enum('unit_type', ['rack', 'frame', 'game']);
            $table->foreignId('breaker_player_id')->nullable()->constrained('players')->nullOnDelete();
            $table->integer('player_1_points')->nullable();
            $table->integer('player_2_points')->nullable();
            $table->unsignedInteger('number_of_units_player_1')->default(0);
            $table->unsignedInteger('number_of_units_player_2')->default(0);
            $table->foreignId('winner_id')->nullable()->constrained('players')->nullOnDelete();
            $table->enum('status', ['in_progress', 'completed']);
            $table->string('win_reason')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->text('notes')->nullable();
            $table->string('finish_type', 32)->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->timestamps();

            $table->unique(['challenge_id', 'unit_number'], 'challenge_units_challenge_number_unique');
            $table->index(['challenge_id', 'status', 'voided_at'], 'challenge_units_status_index');
        });

        Schema::create('challenge_shots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('challenge_match_id')->constrained('challenges_matches')->cascadeOnDelete();
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignId('player_id')->constrained('players')->restrictOnDelete();
            $table->unsignedInteger('shot_number');
            $table->unsignedInteger('visit_number')->nullable();
            $table->enum('shot_type', ['break', 'pot_attempt', 'safety', 'escape', 'other']);
            $table->enum('shot_result', ['success', 'miss', 'foul']);
            $table->json('ball_types')->nullable();
            $table->unsignedInteger('balls_potted')->default(0);
            $table->unsignedInteger('points_awarded')->default(0);
            $table->boolean('is_foul')->default(false);
            $table->timestamps();

            $table->unique(['challenge_match_id', 'idempotency_key'], 'challenge_shots_unit_idempotency_unique');
            $table->unique(['challenge_match_id', 'shot_number'], 'challenge_shots_unit_number_unique');
        });

        Schema::create('challenge_scoring_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('challenge_id')->nullable()->constrained('challenges')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('idempotency_key', 64);
            $table->string('action_type', 40);
            $table->unsignedInteger('expected_score_revision')->nullable();
            $table->string('payload_hash', 64);
            $table->json('result_payload')->nullable();
            $table->timestamps();

            $table->unique(['actor_user_id', 'idempotency_key'], 'challenge_submissions_actor_key_unique');
            $table->index(['challenge_id', 'created_at'], 'challenge_submissions_challenge_created_index');
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE challenges ADD CONSTRAINT challenges_win_condition_shape_chk CHECK ((win_condition_type = 'best_of' AND best_of IS NOT NULL AND best_of > 0 AND MOD(best_of, 2) = 1 AND race_to IS NULL) OR (win_condition_type = 'race_to' AND race_to IS NOT NULL AND race_to > 0 AND best_of IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('challenge_scoring_submissions');
        Schema::dropIfExists('challenge_shots');
        Schema::dropIfExists('challenges_matches');
        Schema::dropIfExists('challenges');
    }
};
