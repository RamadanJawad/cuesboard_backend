<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('competition_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained('competitions')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $statuses = "'pending', 'payment_link_sent', 'payment_under_review', 'approved', 'rejected', 'payment_rejected'";
            if (DB::connection()->getDriverName() === 'sqlite') {
                $table->enum('status', explode(', ', str_replace("'", '', $statuses)))->default('pending');
            } else {
                $table->string('status', 32)->default('pending');
            }
            $table->string('payment_link', 2048)->nullable();
            $table->dateTime('payment_link_prepared_at')->nullable();
            $table->dateTime('payment_link_sent_at')->nullable();
            $table->foreignId('payment_link_sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('entry_fee_amount', 12, 2);
            $table->char('currency', 3)->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unsignedTinyInteger('active_slot')->nullable()->virtualAs(
                "CASE WHEN status IN ('pending', 'payment_link_sent', 'payment_under_review', 'approved') THEN 1 ELSE NULL END",
            );
            $table->unique(
                ['competition_id', 'user_id', 'active_slot'],
                'competition_registrations_active_unique',
            );
            $table->index(
                ['competition_id', 'status', 'created_at', 'id'],
                'competition_registrations_comp_status_created_idx',
            );
            $table->index(
                ['user_id', 'created_at', 'id'],
                'competition_registrations_user_created_idx',
            );
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE competition_registrations ADD CONSTRAINT competition_registrations_status_chk CHECK (status IN ('pending', 'payment_link_sent', 'payment_under_review', 'approved', 'rejected', 'payment_rejected'))");
            DB::statement('ALTER TABLE competition_registrations ADD CONSTRAINT competition_registrations_fee_nonnegative_chk CHECK (entry_fee_amount >= 0)');
            DB::statement('ALTER TABLE competition_registrations ADD CONSTRAINT competition_registrations_currency_chk CHECK ((entry_fee_amount = 0 AND currency IS NULL) OR (entry_fee_amount > 0 AND currency IS NOT NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_registrations');
    }
};
