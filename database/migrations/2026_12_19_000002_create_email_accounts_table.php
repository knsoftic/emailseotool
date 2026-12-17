<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailboxes (usman@hunario.com). Postfix and Dovecot read email, password_hash,
 * quota_mb and is_active from this table, so a row here is the mailbox.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('domain_id')->constrained()->restrictOnDelete();
            $table->string('local_part', 64);
            $table->string('email')->unique();
            $table->string('password_hash'); // {SHA512-CRYPT}$6$... (Dovecot format)
            $table->unsignedInteger('quota_mb');
            $table->unsignedBigInteger('used_bytes')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('imap_enabled')->default(true);
            $table->boolean('smtp_enabled')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['domain_id', 'local_part']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_accounts');
    }
};
