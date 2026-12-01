<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('subscription_packages', function (Blueprint $table): void {
            $table->boolean('allow_multiple_scoreboard_devices')->default(false);
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->boolean('allow_multiple_scoreboard_devices')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn('allow_multiple_scoreboard_devices');
        });

        Schema::table('subscription_packages', function (Blueprint $table): void {
            $table->dropColumn('allow_multiple_scoreboard_devices');
        });
    }
};
