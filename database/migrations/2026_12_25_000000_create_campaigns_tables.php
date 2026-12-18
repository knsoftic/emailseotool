<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email campaigns: one template sent from one mailbox to contacts picked with
 * filters, a few emails a minute, and the result of every email (sent,
 * delivered, failed, replied, unsubscribed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('email_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('subject', 200);       // copied from the template when the campaign is made
            $table->longText('body');
            $table->json('filters')->nullable();  // how the contacts were picked, for the report
            $table->string('send_to', 10)->default('first'); // first | all (emails of a contact)
            $table->unsignedSmallInteger('per_hour')->default(30);
            $table->string('status', 12)->default('scheduled'); // scheduled | sending | paused | completed | cancelled
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('next_send_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('notice', 300)->nullable(); // why sending waits (daily limit, mailbox off, ...)
            $table->timestamps();

            $table->index(['status', 'next_send_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 191);
            $table->string('domain', 191);
            $table->string('site_name', 120)->nullable();
            $table->string('status', 12)->default('pending'); // pending | sent | delivered | failed | replied | unsubscribed | cancelled
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('message_id', 250)->nullable();
            $table->string('token', 40)->unique(); // unsubscribe link
            $table->string('error', 300)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->unsignedInteger('reply_uid')->nullable();
            $table->string('reply_subject', 200)->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'email']);
            $table->index(['campaign_id', 'status']);
            $table->index('message_id');
            $table->index(['status', 'sent_at']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->timestamp('unsubscribed_at')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('unsubscribed_at');
        });
        Schema::dropIfExists('campaign_recipients');
        Schema::dropIfExists('campaigns');
    }
};
