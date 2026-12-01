<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_packages', function (Blueprint $table): void {
            $table->boolean('allow_use_customize_bracket_seed')->nullable()->default(null);
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->boolean('allow_use_customize_bracket_seed')->nullable()->default(null);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn('allow_use_customize_bracket_seed');
        });

        Schema::table('subscription_packages', function (Blueprint $table): void {
            $table->dropColumn('allow_use_customize_bracket_seed');
        });
    }
};
