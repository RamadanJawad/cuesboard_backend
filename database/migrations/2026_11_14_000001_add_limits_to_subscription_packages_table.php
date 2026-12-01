<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('subscription_packages', function (Blueprint $table): void {
            $table->unsignedInteger('number_of_competitions')->nullable();
            $table->unsignedInteger('max_players_per_competition')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_packages', function (Blueprint $table): void {
            $table->dropColumn(['number_of_competitions', 'max_players_per_competition']);
        });
    }
};
