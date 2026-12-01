<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('competition_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('competition_id')->constrained('competitions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['competition_id', 'user_id'], 'competition_invitations_competition_user_unique');
            $table->index(['user_id', 'created_at', 'id'], 'competition_invitations_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_invitations');
    }
};
