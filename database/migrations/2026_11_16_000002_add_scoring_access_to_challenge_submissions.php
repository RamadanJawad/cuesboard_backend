<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('challenge_scoring_submissions', function (Blueprint $table): void {
            $table->foreignId('actor_user_id')->nullable()->change();
            $table->foreignId('scoring_access_id')->nullable()
                ->after('actor_user_id')
                ->constrained('challenge_scoring_accesses')->nullOnDelete();
            $table->unique(['scoring_access_id', 'idempotency_key'], 'challenge_submissions_access_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('challenge_scoring_submissions', function (Blueprint $table): void {
            $table->dropUnique('challenge_submissions_access_key_unique');
            $table->dropConstrainedForeignId('scoring_access_id');
            $table->foreignId('actor_user_id')->nullable(false)->change();
        });
    }
};
