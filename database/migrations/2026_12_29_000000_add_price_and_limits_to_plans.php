<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plans get a price, a number of mailboxes and a number of contacts, and one
 * plan can be the default that every new user gets. Users get the two new
 * limits too (copied from their plan, like storage); null = no limit, so
 * existing users keep working as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('price')->default(0)->after('description'); // whole rupees; 0 = free
            $table->unsignedSmallInteger('mailbox_limit')->nullable()->after('daily_send_limit');
            $table->unsignedInteger('contact_limit')->nullable()->after('mailbox_limit');
            $table->boolean('is_default')->default(false)->after('duration_days');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('mailbox_limit')->nullable()->after('daily_send_limit');
            $table->unsignedInteger('contact_limit')->nullable()->after('mailbox_limit');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['mailbox_limit', 'contact_limit']);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['price', 'mailbox_limit', 'contact_limit', 'is_default']);
        });
    }
};
