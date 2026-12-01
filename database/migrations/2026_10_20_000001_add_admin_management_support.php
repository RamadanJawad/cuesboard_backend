<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->boolean('admin_blocked')->default(false)->after('verified_at');
        });

        Schema::table('organizers', function (Blueprint $table) {
            $table->boolean('admin_blocked')->default(false)->after('established_at');
        });

        Schema::create('admin_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80);
            $table->string('target_type', 120)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('before_state')->nullable();
            $table->json('after_state')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index(['target_type', 'target_id', 'created_at'], 'admin_audits_target_created_idx');
            $table->index(['actor_user_id', 'created_at'], 'admin_audits_actor_created_idx');
        });

        Schema::create('admin_impersonations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('target_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('target_organizer_id')->constrained('organizers')->restrictOnDelete();
            $table->string('exchange_code_hash', 64)->unique();
            $table->unsignedBigInteger('access_token_id')->nullable()->index();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['admin_user_id', 'created_at'], 'admin_imp_admin_created_idx');
            $table->index(['target_user_id', 'created_at'], 'admin_imp_target_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_impersonations');
        Schema::dropIfExists('admin_audits');
        Schema::table('organizers', fn (Blueprint $table) => $table->dropColumn('admin_blocked'));
        Schema::table('players', fn (Blueprint $table) => $table->dropColumn('admin_blocked'));
    }
};
