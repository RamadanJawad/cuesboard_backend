<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('competition_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('stored_path');
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('file_size');
            $table->timestamps();
            $table->index(['competition_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_documents');
    }
};
