<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('competitions', 'accepted_payment_methods')) {
            Schema::table('competitions', function (Blueprint $table): void {
                $table->json('accepted_payment_methods')->nullable();
            });
        }

        Schema::table('competition_registrations', function (Blueprint $table): void {
            if (!Schema::hasColumn('competition_registrations', 'payment_method')) {
                $table->string('payment_method', 32)->nullable()->after('status');
            }
            if (!Schema::hasColumn('competition_registrations', 'payment_instructions')) {
                $table->json('payment_instructions')->nullable()->after('payment_method');
            }
            if (!Schema::hasColumn('competition_registrations', 'payment_instructions_sent_at')) {
                $table->dateTime('payment_instructions_sent_at')->nullable();
            }
            if (!Schema::hasColumn('competition_registrations', 'payment_instructions_sent_by')) {
                $table->foreignId('payment_instructions_sent_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('competition_registrations', 'payment_rejection_reason')) {
                $table->text('payment_rejection_reason')->nullable();
            }
            if (!Schema::hasColumn('competition_registrations', 'cash_received_at')) {
                $table->dateTime('cash_received_at')->nullable();
            }
            if (!Schema::hasColumn('competition_registrations', 'cash_received_by')) {
                $table->foreignId('cash_received_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        // Install a replacement left-prefix index before dropping the unique index.
        // MySQL requires a supporting index to remain present for the registration_id FK.
        if (!Schema::hasIndex('registration_payment_proofs', 'registration_payment_proofs_attempt_idx')) {
            Schema::table('registration_payment_proofs', function (Blueprint $table): void {
                $table->index(['registration_id', 'id'], 'registration_payment_proofs_attempt_idx');
            });
        }

        if (Schema::hasIndex('registration_payment_proofs', 'registration_payment_proofs_registration_id_unique')) {
            Schema::table('registration_payment_proofs', function (Blueprint $table): void {
                $table->dropUnique('registration_payment_proofs_registration_id_unique');
            });
        }

        Schema::table('registration_payment_proofs', function (Blueprint $table): void {
            if (!Schema::hasColumn('registration_payment_proofs', 'attempt_number')) {
                $table->unsignedInteger('attempt_number')->default(1);
            }
            if (!Schema::hasColumn('registration_payment_proofs', 'rejected_at')) {
                $table->dateTime('rejected_at')->nullable();
            }
            if (!Schema::hasColumn('registration_payment_proofs', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable();
            }
        });

        if (!Schema::hasTable('registration_payment_method_history')) {
            Schema::create('registration_payment_method_history', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('registration_id')->constrained('competition_registrations')->cascadeOnDelete();
                $table->string('from_method', 32)->nullable();
                $table->string('to_method', 32);
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['registration_id', 'created_at', 'id'], 'registration_payment_method_history_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_payment_method_history');
        Schema::table('registration_payment_proofs', function (Blueprint $table): void {
            $table->dropColumn(['attempt_number', 'rejected_at', 'rejection_reason']);
            // Keep the replacement index because the registration_id FK requires it.
            // Proof attempts may exist for one registration after payment retries,
            // so restoring the old unique index is not safe.
        });
        Schema::table('competition_registrations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_instructions_sent_by');
            $table->dropConstrainedForeignId('cash_received_by');
            $table->dropColumn([
                'payment_method', 'payment_instructions', 'payment_instructions_sent_at',
                'payment_rejection_reason', 'cash_received_at',
            ]);
        });
        Schema::table('competitions', function (Blueprint $table): void {
            $table->dropColumn('accepted_payment_methods');
        });
    }
};
