<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('type', ['user', 'admin', 'management'])->default('user')->change();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('users')->where('type', 'management')->exists()) {
            throw new \RuntimeException('Cannot roll back the Management account type while Management accounts exist.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->enum('type', ['user', 'admin'])->default('user')->change();
        });
    }
};
