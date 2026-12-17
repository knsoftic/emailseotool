<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per sent or received email with the real server result. Filled by the
 * mail integration (Phase 4/5); the admin dashboard statistics read it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            // Kept when the mailbox is deleted, so platform statistics stay correct.
            $table->foreignId('email_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 3); // in | out
            $table->string('message_id')->nullable()->index();
            $table->string('from_email')->nullable();
            $table->string('to_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('status', 20); // queued | sent | failed | bounced | received
            $table->text('smtp_response')->nullable();
            $table->timestamps();

            $table->index(['direction', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
    }
};
