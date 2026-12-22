<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A campaign can send from several of the user's mailboxes (each email from
 * one of them, in turn, in random order). Each recipient keeps the mailbox
 * its email went out from: replies are looked for there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_email_account', function (Blueprint $table) {
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_account_id')->constrained()->cascadeOnDelete();
            $table->primary(['campaign_id', 'email_account_id']);
        });

        Schema::table('campaign_recipients', function (Blueprint $table) {
            $table->foreignId('email_account_id')->nullable()->after('contact_id')->constrained()->nullOnDelete();
        });

        // Campaigns made before: their one mailbox.
        DB::statement('INSERT INTO campaign_email_account (campaign_id, email_account_id)
            SELECT id, email_account_id FROM campaigns WHERE email_account_id IS NOT NULL');
        DB::statement('UPDATE campaign_recipients SET email_account_id =
            (SELECT campaigns.email_account_id FROM campaigns WHERE campaigns.id = campaign_recipients.campaign_id)
            WHERE sent_at IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('campaign_recipients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('email_account_id');
        });
        Schema::dropIfExists('campaign_email_account');
    }
};
