<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 2: full user profile (username, phone) and per-user limits
 * (storage, daily sending, account expiry).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->after('name');
            $table->string('phone', 30)->nullable()->after('email');
            $table->unsignedInteger('storage_limit_mb')->default(2048)->after('is_active');
            $table->unsignedInteger('daily_send_limit')->default(100)->after('storage_limit_mb');
            $table->timestamp('expires_at')->nullable()->after('daily_send_limit');
            $table->timestamp('last_login_at')->nullable()->after('expires_at');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
        });

        // Existing users get a username made from their email address.
        $taken = [];
        foreach (DB::table('users')->orderBy('id')->get(['id', 'email']) as $user) {
            $base = Str::limit(preg_replace('/[^a-z0-9._-]/', '', Str::lower(Str::before($user->email, '@'))), 40, '') ?: 'user';
            $username = $base;
            for ($i = 2; isset($taken[$username]); $i++) {
                $username = $base.$i;
            }
            $taken[$username] = true;
            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable(false)->change();
            $table->unique('username');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn([
                'username', 'phone', 'storage_limit_mb', 'daily_send_limit',
                'expires_at', 'last_login_at', 'last_login_ip',
            ]);
        });
    }
};
