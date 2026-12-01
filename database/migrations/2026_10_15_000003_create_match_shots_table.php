<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_shots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_detail_id')->constrained('match_details')->cascadeOnDelete();
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignId('player_id')->constrained('players')->restrictOnDelete();
            $table->integer('shot_number');
            $table->integer('visit_number')->nullable();
            $table->enum('shot_type', ['break', 'pot_attempt', 'safety', 'escape', 'other']);
            $table->enum('shot_result', ['success', 'miss', 'foul']);
            $table->json('ball_types')->nullable();
            $table->integer('balls_potted')->default(0);
            $table->integer('points_awarded')->default(0);
            $table->boolean('is_foul')->default(false);
            $table->timestamps();

            $table->unique(['match_detail_id', 'idempotency_key'], 'match_shots_detail_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_shots');
    }
};
