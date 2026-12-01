<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('competition_registrations', function (Blueprint $table): void {
            $table->string('registration_source', 32)->default('player')->after('status');
            $table->dateTime('payment_waived_at')->nullable()->after('payment_method');
            $table->foreignId('payment_waived_by')->nullable()->after('payment_waived_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('competition_registrations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_waived_by');
            $table->dropColumn(['registration_source', 'payment_waived_at']);
        });
    }
};
