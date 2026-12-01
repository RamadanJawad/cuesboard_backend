<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizer_id')->constrained('organizers')->restrictOnDelete();
            $table->foreignId('article_category_id')->nullable()->constrained('article_categories')->restrictOnDelete();
            $table->string('title', 180)->nullable();
            $table->string('slug', 220)->nullable()->unique();
            $table->longText('description')->nullable();
            $table->string('cover', 1024)->nullable();
            $table->string('redirect_type', 20)->nullable();
            $table->foreignId('redirect_player_id')->nullable()->constrained('players')->nullOnDelete();
            $table->foreignId('redirect_competition_id')->nullable()->constrained('competitions')->nullOnDelete();
            $table->boolean('is_featured')->default(false);
            $table->string('status', 32)->default('draft');
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organizer_id', 'status', 'created_at', 'id'], 'articles_organizer_status_created_idx');
            $table->index(['status', 'is_featured', 'published_at', 'id'], 'articles_public_featured_idx');
            $table->index(['article_category_id', 'status', 'is_featured', 'published_at', 'id'], 'articles_category_public_idx');
            $table->index(['status', 'submitted_at', 'id'], 'articles_review_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
