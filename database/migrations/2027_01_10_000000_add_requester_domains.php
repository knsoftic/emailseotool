<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The domains an account requester may ask for mailboxes on: all domains
 * (also ones added later, the default) or only the ones the admin ticked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('requester_all_domains')->default(true)->after('requester_id');
        });

        Schema::create('domain_requester', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('domain_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'domain_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_requester');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('requester_all_domains');
        });
    }
};
