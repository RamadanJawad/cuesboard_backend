<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('registration_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')
                ->constrained('competition_registrations')
                ->cascadeOnDelete();
            $statuses = ['pending', 'payment_link_sent', 'payment_under_review', 'approved', 'rejected', 'payment_rejected'];
            if (DB::connection()->getDriverName() === 'sqlite') {
                $table->enum('from_status', $statuses)->nullable();
                $table->enum('to_status', $statuses);
            } else {
                $table->string('from_status', 32)->nullable();
                $table->string('to_status', 32);
            }
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['registration_id', 'created_at', 'id'],
                'registration_status_history_registration_created_idx',
            );
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE registration_status_history ADD CONSTRAINT registration_status_history_from_chk CHECK (from_status IS NULL OR from_status IN ('pending', 'payment_link_sent', 'payment_under_review', 'approved', 'rejected', 'payment_rejected'))");
            DB::statement("ALTER TABLE registration_status_history ADD CONSTRAINT registration_status_history_to_chk CHECK (to_status IN ('pending', 'payment_link_sent', 'payment_under_review', 'approved', 'rejected', 'payment_rejected'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_status_history');
    }
};
