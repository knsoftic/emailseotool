<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mail domains (hunario.com, knsoftic.com, ...). Postfix reads `name` and
 * `is_active` to decide which domains it accepts mail for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('mail_host');
            $table->boolean('is_active')->default(true);

            // Result of the last DNS check: null = not checked yet.
            $table->boolean('mx_ok')->nullable();
            $table->boolean('spf_ok')->nullable();
            $table->boolean('dkim_ok')->nullable();
            $table->boolean('dmarc_ok')->nullable();
            $table->boolean('ssl_ok')->nullable();
            $table->json('dns_report')->nullable();

            $table->string('dkim_selector', 63)->default('mail');
            $table->text('dkim_public_key')->nullable();
            $table->text('dkim_private_key')->nullable(); // encrypted with APP_KEY

            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domains');
    }
};
