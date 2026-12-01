<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('full_name')->nullable();
            $table->string('city')->nullable();
            $table->enum('playing_status', ['pro', 'semi-pro', 'amateur'])->nullable();
            $table->date('birthdate')->nullable();
            $table->enum('gender', ['male', 'female'])->nullable();
            $table->text('bio')->nullable();
            $table->string('website', 2048)->nullable();
            $table->string('facebook', 2048)->nullable();
            $table->string('instagram', 2048)->nullable();
            $table->string('youtube', 2048)->nullable();
            $table->string('image')->nullable();
            $table->string('cover')->nullable();
            $table->integer('tournaments')->default(0);
            $table->integer('leagues')->default(0);
            $table->integer('wins')->default(0);
            $table->integer('loses')->default(0);
            $table->integer('international_rank')->default(0);
            $table->integer('cue_rank')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('players');
    }
};
