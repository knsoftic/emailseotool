<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7: subscription plans. A plan holds a storage limit, a daily sending
 * limit and a length in days; giving it to a user copies the limits onto the
 * user and sets their account expiry. Users keep their limits when a plan is
 * deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('description', 255)->nullable();
            $table->unsignedInteger('storage_limit_mb');
            $table->unsignedInteger('daily_send_limit');
            $table->unsignedSmallInteger('duration_days')->nullable(); // null = no end date
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('is_active')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
        });

        Schema::dropIfExists('plans');
    }
};
