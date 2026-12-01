<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('verification_code', 4)->nullable();
            $table->timestamp('verification_code_expires_at')->nullable();
            $table->string('temp_email')->nullable()->unique();
            $table->string('temp_email_verification_code', 4)->nullable();
            $table->timestamp('temp_email_verification_code_expires_at')->nullable();
            $table->string('preferred_locale', 10)->default('en');
            $table->string('password');
            $table->string('timezone')->nullable();
            $table->enum('status', ['ACTIVE','SUSPENDED','BLOCKED'])->default('ACTIVE');
            $table->enum('type', ['user', 'admin'])->default('user');
            $table->boolean('player_profile_complete')->default(false);
            $table->boolean('organizer_profile_complete')->default(false);
            $table->boolean('is_organizer')->default(false);
            $table->rememberToken();

            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
