<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Emails to users: which ones they want, and what was already sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_settings', function (Blueprint $table) {
            $table->boolean('notify_new_mail')->default(true);
            $table->boolean('notify_campaigns')->default(true);
            $table->boolean('notify_account')->default(true);
        });

        Schema::table('users', function (Blueprint $table) {
            // Last "new email while you were away" alert.
            $table->dateTime('new_mail_notified_at')->nullable();
        });

        Schema::table('email_accounts', function (Blueprint $table) {
            // Inbox UIDNEXT up to which new emails were announced (or seen).
            $table->unsignedInteger('notified_uidnext')->nullable();
        });

        // One row per reminder already sent, so it goes out once
        // (e.g. "plan-ending:2027-01-21").
        Schema::create('sent_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 150);
            $table->dateTime('created_at');
            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sent_notifications');
        Schema::table('email_accounts', fn (Blueprint $table) => $table->dropColumn('notified_uidnext'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('new_mail_notified_at'));
        Schema::table('user_settings', fn (Blueprint $table) => $table->dropColumn(['notify_new_mail', 'notify_campaigns', 'notify_account']));
    }
};
