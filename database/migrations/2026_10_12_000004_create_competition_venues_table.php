<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('competition_venues', function (Blueprint $table) {
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venue_id')->constrained('venues')->cascadeOnDelete();
            $table->primary(['competition_id', 'venue_id']);
            $table->index(['venue_id', 'competition_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_venues');
    }
};
