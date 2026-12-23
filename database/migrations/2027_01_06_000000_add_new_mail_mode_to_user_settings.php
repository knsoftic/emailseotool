<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the user gets an email at their login address about new mail:
 * instant (every new email, right away), away (only while away from the
 * panel, the old behaviour) or off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_settings', function (Blueprint $table) {
            $table->string('new_mail_mode', 10)->default('away')->after('notify_new_mail');
        });

        DB::table('user_settings')->where('notify_new_mail', false)->update(['new_mail_mode' => 'off']);
    }

    public function down(): void
    {
        Schema::table('user_settings', function (Blueprint $table) {
            $table->dropColumn('new_mail_mode');
        });
    }
};
