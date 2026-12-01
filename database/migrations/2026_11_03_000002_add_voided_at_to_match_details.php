<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_details', function (Blueprint $table): void {
            $table->dateTime('voided_at')->nullable()->after('finish_type');
        });
    }

    public function down(): void
    {
        Schema::table('match_details', function (Blueprint $table): void {
            $table->dropColumn('voided_at');
        });
    }
};
