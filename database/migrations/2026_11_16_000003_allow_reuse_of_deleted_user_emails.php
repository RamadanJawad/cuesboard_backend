<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite', 'pgsql'], true)) {
            throw new RuntimeException('Active-user email uniqueness is not configured for this database driver.');
        }

        // Reset codes belong to the old account and must not work for a replacement.
        DB::table('forget_passwords')->whereExists(function ($query) {
            $query->selectRaw('1')->from('users')->whereColumn('users.email', 'forget_passwords.email')->whereNotNull('users.deleted_at');
        })->whereNotExists(function ($query) {
            $query->selectRaw('1')->from('users')->whereColumn('users.email', 'forget_passwords.email')->whereNull('users.deleted_at');
        })->delete();

        Schema::table('forget_passwords', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
        });
        DB::table('forget_passwords')->update([
            'user_id' => DB::table('users')->select('id')->whereColumn('users.email', 'forget_passwords.email')->whereNull('deleted_at')->limit(1),
        ]);

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('active_email')->nullable()->storedAs('IF(`deleted_at` IS NULL, `email`, NULL)');
                $table->string('active_temp_email')->nullable()->storedAs('IF(`deleted_at` IS NULL, `temp_email`, NULL)');
                $table->unique('active_email');
                $table->unique('active_temp_email');
            });
        } else {
            DB::statement('CREATE UNIQUE INDEX users_active_email_unique ON users (email) WHERE deleted_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX users_active_temp_email_unique ON users (temp_email) WHERE deleted_at IS NULL');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_email_unique');
            $table->dropUnique('users_temp_email_unique');
        });
    }

    public function down(): void
    {
        // Restoring the old constraints can fail if deleted and active rows share an address.
        Schema::table('users', function (Blueprint $table) {
            $table->unique('email');
            $table->unique('temp_email');
        });
        Schema::table('forget_passwords', fn (Blueprint $table) => $table->dropConstrainedForeignId('user_id'));
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_active_email_unique');
                $table->dropUnique('users_active_temp_email_unique');
                $table->dropColumn(['active_email', 'active_temp_email']);
            });
        } else {
            DB::statement('DROP INDEX users_active_email_unique');
            DB::statement('DROP INDEX users_active_temp_email_unique');
        }
    }
};
