<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-ups: a campaign can send up to a few more emails to each contact
 * who has not replied, a chosen number of days apart, in the same
 * conversation (thread). They stop on a reply, a bounce or an unsubscribe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_template_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('position');   // 1 = first follow-up
            $table->unsignedSmallInteger('wait_days'); // after the email before it
            $table->longText('body');                  // copied from the template when the campaign is made
            $table->timestamps();

            $table->unique(['campaign_id', 'position']);
        });

        Schema::table('campaign_recipients', function (Blueprint $table) {
            $table->unsignedTinyInteger('follow_ups_sent')->default(0)->after('unsubscribed_at');
            $table->timestamp('next_follow_up_at')->nullable()->after('follow_ups_sent');
            $table->timestamp('last_follow_up_at')->nullable()->after('next_follow_up_at');
            // Why follow-ups ended before the last one: replied | failed | unsubscribed | stopped | error
            $table->string('follow_up_stopped', 20)->nullable()->after('last_follow_up_at');
            $table->json('thread_ids')->nullable()->after('follow_up_stopped'); // Message-IDs of the follow-ups sent

            $table->index('next_follow_up_at');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_recipients', function (Blueprint $table) {
            $table->dropIndex(['next_follow_up_at']);
            $table->dropColumn(['follow_ups_sent', 'next_follow_up_at', 'last_follow_up_at', 'follow_up_stopped', 'thread_ids']);
        });
        Schema::dropIfExists('campaign_follow_ups');
    }
};
