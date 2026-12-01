<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('matches')->cascadeOnDelete();
            $table->integer('unit_number');
            $table->enum('unit_type', ['rack', 'frame', 'game']);
            $table->foreignId('breaker_player_id')->nullable()->constrained('players')->nullOnDelete();
            $table->integer('player_1_points')->nullable();
            $table->integer('player_2_points')->nullable();
            $table->integer('number_of_units_player_1')->default(0);
            $table->integer('number_of_units_player_2')->default(0);
            $table->foreignId('winner_id')->nullable()->constrained('players')->nullOnDelete();
            $table->enum('status', ['in_progress', 'completed']);
            $table->string('win_reason')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_details');
    }
};
