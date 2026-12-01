<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organizers', function (Blueprint $table) {
            $table->foreignId('country_id')->nullable()->change();
            $table->string('name')->nullable()->change();
            $table->string('email')->nullable()->change();
            $table->string('phone')->nullable()->change();
            $table->string('logo')->nullable()->change();
            $table->year('established_at')->nullable()->change();
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('organizer_id')->nullable()->constrained('organizers')->restrictOnDelete();
            $table->unsignedInteger('number_of_competitions')->nullable();
            $table->unsignedInteger('number_of_used_competitions')->nullable();
            $table->unsignedInteger('max_players_per_competition')->nullable();
            $table->index(['organizer_id', 'status']);
        });
        // Only identity can be reconstructed; historical limits and usage remain unknown.
        DB::table('subscriptions')->whereNull('organizer_id')->update([
            'organizer_id' => DB::table('organizers')->select('id')->whereColumn('organizers.user_id', 'subscriptions.user_id')->limit(1),
        ]);
        Schema::table('competitions', function (Blueprint $table) {
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->restrictOnDelete();
            $table->string('idempotency_key', 128)->nullable();
            $table->unique(['organizer_id', 'idempotency_key']);
        });
        Schema::create('competition_submission_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizer_id')->constrained('organizers')->restrictOnDelete();
            $table->string('key', 128);
            $table->foreignId('competition_id')->nullable()->constrained('competitions')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organizer_id', 'key']);
        });
        Schema::create('package_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_package_id')->constrained('subscription_packages')->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->unique()->constrained('subscriptions')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('read_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('package_requests');
        Schema::dropIfExists('competition_submission_keys');
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropUnique(['organizer_id', 'idempotency_key']);
            $table->dropConstrainedForeignId('subscription_id');
            $table->dropColumn('idempotency_key');
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['organizer_id', 'status']);
            $table->dropConstrainedForeignId('organizer_id');
            $table->dropColumn(['number_of_competitions', 'number_of_used_competitions', 'max_players_per_competition']);
        });
        // Nullable profile columns cannot safely be made non-null again when incomplete rows exist.
    }
};
