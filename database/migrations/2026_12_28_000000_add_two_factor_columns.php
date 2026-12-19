<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8: two-factor login for users and admins. The secret is stored
 * encrypted, the recovery codes only as hashes, and the last accepted time
 * step so the same code cannot be used twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'admins'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->text('two_factor_secret')->nullable()->after('password');
                $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
                $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
                $table->unsignedBigInteger('two_factor_last_step')->nullable()->after('two_factor_confirmed_at');
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'admins'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step']);
            });
        }
    }
};
