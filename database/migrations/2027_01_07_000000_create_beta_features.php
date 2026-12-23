<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beta features: new tools only beta testers (chosen by the admin) see until
 * the admin makes them public. First one: the domain authority checker
 * (Moz DA/PA, Ahrefs DR, Open PageRank) with its API keys and saved results.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_beta_tester')->default(false)->after('role');
        });

        // One row per feature that was ever switched; no row = still in beta.
        Schema::create('feature_flags', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->boolean('is_public')->default(false);
            $table->timestamp('made_public_at')->nullable();
            $table->timestamps();
        });

        // Settings the admin enters in the panel (values encrypted).
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Last known scores per domain, shared by all users (saves API credits).
        Schema::create('domain_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 253)->unique();
            $table->unsignedTinyInteger('moz_da')->nullable();
            $table->unsignedTinyInteger('moz_pa')->nullable();
            $table->unsignedTinyInteger('moz_spam_score')->nullable();
            $table->decimal('ahrefs_dr', 4, 1)->nullable();
            $table->decimal('opr_score', 4, 2)->nullable();
            $table->unsignedBigInteger('opr_rank')->nullable();
            $table->json('errors')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        // Which user checked which domain when (their list and daily limit).
        Schema::create('domain_metric_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('domain_metric_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_metric_checks');
        Schema::dropIfExists('domain_metrics');
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('feature_flags');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_beta_tester');
        });
    }
};
