<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_placeholder')->default(false)->after('status');
        });

        Schema::table('players', function (Blueprint $table): void {
            $table->boolean('is_placeholder')->default(false)->after('admin_blocked');
        });

        Schema::table('competition_submission_keys', function (Blueprint $table): void {
            $table->char('payload_hash', 64)->nullable()->after('competition_id');
        });

        Schema::create('competition_roster_submission_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organizer_id')->constrained('organizers')->cascadeOnDelete();
            $table->foreignId('competition_id')->constrained('competitions')->cascadeOnDelete();
            $table->string('key', 128);
            $table->char('payload_hash', 64);
            $table->timestamps();
            $table->unique(
                ['organizer_id', 'competition_id', 'key'],
                'competition_roster_submission_key_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_roster_submission_keys');

        Schema::table('competition_submission_keys', function (Blueprint $table): void {
            $table->dropColumn('payload_hash');
        });

        Schema::table('players', function (Blueprint $table): void {
            $table->dropColumn('is_placeholder');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_placeholder');
        });
    }
};
