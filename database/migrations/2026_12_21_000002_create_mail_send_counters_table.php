<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Emails a user sent per day, counted by the Postfix policy service the moment
 * Postfix accepts a message. This is what enforces the daily sending limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_send_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('sent')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_send_counters');
    }
};
