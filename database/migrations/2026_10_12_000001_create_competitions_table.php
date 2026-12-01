<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('competitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizer_id')->constrained('organizers')->restrictOnDelete();
            $table->enum('type', ['tournament', 'league']);

            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->string('cover')->nullable();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('city')->nullable();
            $table->enum('visibility', ['public', 'unlisted', 'private'])->nullable();
            $table->enum('status', ['draft', 'published']);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_match_generated')->default(false);
            $table->enum('process_status', [
                'waiting_registration', 'match_generated', 'in_progress', 'completed', 'cancelled',
            ])->default('waiting_registration');
            $table->enum('win_bracket_current_round', [
                'round_of_256', 'round_of_128', 'round_of_64', 'round_of_32', 'round_of_16',
                'quarter_final', 'semi_final', 'final',
            ])->nullable();
            $table->enum('lose_bracket_current_round', [
                'losers_round_1', 'losers_round_2', 'losers_round_3', 'losers_round_4',
                'losers_round_5', 'losers_round_6', 'losers_round_7', 'losers_round_8',
                'losers_round_9', 'losers_round_10', 'losers_round_11', 'losers_round_12',
                'completed',
            ])->nullable();

            $table->string('game_type')->nullable();
            $table->string('discipline')->nullable();
            $table->string('ruleset')->nullable();
            $table->string('format')->nullable();
            $table->enum('win_condition_type', ['race_to', 'best_of']);
            $table->unsignedInteger('race_to')->nullable();
            $table->unsignedInteger('best_of')->nullable();
            $table->unsignedInteger('rounds')->nullable();
            $table->json('points_system')->nullable();
            $table->boolean('handicap')->default(false);
            $table->string('division')->nullable();
            $table->string('break_format')->nullable();
            $table->unsignedInteger('max_players')->nullable();

            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->date('registration_start_date')->nullable();
            $table->date('registration_deadline')->nullable();
            $table->string('timezone')->nullable();
            $table->time('check_in_time')->nullable();
            $table->time('first_match_time')->nullable();
            $table->time('last_match_time')->nullable();
            $table->time('checkout_time')->nullable();
            $table->unsignedInteger('estimated_match_value')->nullable();
            $table->enum('estimated_match_type', ['hour', 'minute'])->nullable();

            $table->enum('registration_type', ['open', 'invite_only'])->nullable();
            $table->boolean('approval_required')->nullable();
            $table->decimal('entry_fee', 12, 2)->nullable();
            $table->decimal('prize_pool', 12, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->text('prize_notes')->nullable();
            $table->text('refund_policy')->nullable();
            $table->text('player_requirements')->nullable();

            $table->text('rules')->nullable();
            $table->string('dress_type')->nullable();
            $table->text('welcome_message')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('support_contact')->nullable();
            $table->string('stream_url', 2048)->nullable();
            $table->json('social_links')->nullable();

            $table->string('season_name')->nullable();
            $table->json('match_days')->nullable();
            $table->string('match_frequency')->nullable();
            $table->unsignedInteger('break_weeks')->nullable();

            $table->foreignId('primary_venue_id')->nullable()->constrained('venues')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(
                ['status', 'visibility', 'is_featured', 'created_at', 'id'],
                'competitions_public_discovery_idx',
            );
            $table->index(['status', 'visibility', 'start_date'], 'competitions_public_start_date_idx');

        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE competitions ADD CONSTRAINT competitions_estimated_match_duration_chk CHECK ((estimated_match_value IS NULL AND estimated_match_type IS NULL) OR (estimated_match_value IS NOT NULL AND estimated_match_type = 'hour' AND estimated_match_value BETWEEN 1 AND 12) OR (estimated_match_value IS NOT NULL AND estimated_match_type = 'minute' AND estimated_match_value BETWEEN 1 AND 60))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('competitions');
    }
};
