<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Postfix queue ID per log row, so re-reading the mail log updates rows instead of
 * adding duplicates (one row per message, direction and recipient).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->string('queue_id', 32)->nullable()->after('email_account_id');
            $table->unique(['queue_id', 'direction', 'to_email']);
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropUnique(['queue_id', 'direction', 'to_email']);
            $table->dropColumn('queue_id');
        });
    }
};
