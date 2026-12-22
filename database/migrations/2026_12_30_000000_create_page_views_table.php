<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Screen time in the user panel: one row per page a student opens, with
 * how long the page was on screen (tab in front, window focused) and how
 * much of that time the mouse, keyboard, scroll or touch was used.
 * Nothing the student types or clicks on is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('route', 100)->nullable();
            $table->string('path', 255);
            $table->dateTime('started_at');
            $table->dateTime('last_seen_at');
            $table->unsignedInteger('visible_seconds')->default(0);
            $table->unsignedInteger('active_seconds')->default(0);

            $table->index(['user_id', 'started_at']);
            $table->index('started_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_views');
    }
};
