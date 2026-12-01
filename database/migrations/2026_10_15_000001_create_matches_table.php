<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained('competitions')->restrictOnDelete();
            $table->integer('match_number');
            $table->integer('winner_plays_against_winner_of_match_number')->nullable()->default(null);
            $table->integer('winner_next_match_number')->nullable()->default(null);
            $table->integer('loser_next_match_number')->nullable()->default(null);
            $table->integer('round_number');
            $table->enum('round_type', [
                'round_of_256', 'round_of_128', 'round_of_64', 'round_of_32', 'round_of_16',
                'quarter_final', 'semi_final', 'final', 'regular_round',
            ]);
            $table->enum('bracket_side', ['winners', 'losers'])->nullable();
            $table->enum('status', ['waiting_for_players', 'ready', 'in_progress', 'completed']);
            $table->foreignId('venue_id')->nullable()->constrained('venues')->nullOnDelete();
            $table->string('table_number')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->foreignId('player_1_id')->nullable()->constrained('players')->nullOnDelete();
            $table->foreignId('player_2_id')->nullable()->constrained('players')->nullOnDelete();
            $table->boolean('is_player_2_bye')->default(false);
            $table->foreignId('player_1_source_match_id')->nullable()->constrained('matches')->nullOnDelete();
            $table->enum('player_1_source_result', ['winner', 'loser'])->nullable();
            $table->foreignId('player_2_source_match_id')->nullable()->constrained('matches')->nullOnDelete();
            $table->enum('player_2_source_result', ['winner', 'loser'])->nullable();
            $table->integer('player_1_score')->default(0);
            $table->integer('player_2_score')->default(0);
            $table->foreignId('winner_id')->nullable()->constrained('players')->nullOnDelete();
            $table->foreignId('loser_id')->nullable()->constrained('players')->nullOnDelete();
            $table->timestamps();

            // A match number identifies one match inside a Competition. This guards
            // winner progression against duplicate destination rows under concurrency.
            $table->unique(['competition_id', 'match_number'], 'matches_competition_match_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matches');
    }
};
