<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_details', function (Blueprint $table): void {
            $table->string('finish_type', 32)->nullable()->default(null);
        });
    }

    public function down(): void
    {
        Schema::table('match_details', function (Blueprint $table): void {
            $table->dropColumn('finish_type');
        });
    }
};
