<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contacts get the site's own name and what it sells (guest post / link
 * insertion). Niches become a list the admin keeps; the category field is
 * folded into the niche, so a contact with only a category keeps it there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('site_name', 120)->nullable()->after('domain');
            $table->string('post_type', 20)->nullable()->after('link_type'); // guest_post | link_insertion | both
            $table->index(['user_id', 'post_type']);
        });

        Schema::create('niches', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->timestamps();
        });

        DB::table('contacts')->whereNull('niche')->whereNotNull('category')->update(['niche' => DB::raw('category')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('niches');

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'post_type']);
            $table->dropColumn(['site_name', 'post_type']);
        });
    }
};
