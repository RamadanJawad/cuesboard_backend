<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('subscription_packages', function (Blueprint $table): void {
            $table->boolean('is_set_score_after_match_completed')->nullable()->default(null);
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->boolean('is_set_score_after_match_completed')->nullable()->default(null);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn('is_set_score_after_match_completed');
        });

        Schema::table('subscription_packages', function (Blueprint $table): void {
            $table->dropColumn('is_set_score_after_match_completed');
        });
    }
};
