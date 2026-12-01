<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('registration_payment_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')
                ->unique()
                ->constrained('competition_registrations')
                ->cascadeOnDelete();
            $table->string('file_path', 1024);
            $table->string('original_filename', 255);
            $table->string('mime_type', 127);
            $table->unsignedInteger('file_size');
            $table->dateTime('submitted_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_payment_proofs');
    }
};
