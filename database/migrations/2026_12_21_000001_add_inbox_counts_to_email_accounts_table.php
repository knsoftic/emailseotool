<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inbox message and unread counts, copied from Dovecot by `mail:sync-usage`
 * (null = not synced yet).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_accounts', function (Blueprint $table) {
            $table->unsignedInteger('inbox_messages')->nullable()->after('used_bytes');
            $table->unsignedInteger('inbox_unread')->nullable()->after('inbox_messages');
        });
    }

    public function down(): void
    {
        Schema::table('email_accounts', function (Blueprint $table) {
            $table->dropColumn(['inbox_messages', 'inbox_unread']);
        });
    }
};
