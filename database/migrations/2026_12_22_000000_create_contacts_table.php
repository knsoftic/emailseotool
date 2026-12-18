<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email marketing (Phase 6): the websites a user reaches out to (guest posts),
 * with their emails and SEO details. Each user sees only their own contacts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('website');           // as typed, e.g. https://example.com/blog
            $table->string('domain', 191);       // example.com (lowercase, no www): one contact per domain
            $table->json('emails');              // ["editor@example.com", ...]
            $table->string('contact_name', 120)->nullable();
            $table->string('category', 80)->nullable();
            $table->string('niche', 80)->nullable();
            $table->unsignedTinyInteger('da')->nullable();          // Moz Domain Authority 0-100
            $table->unsignedTinyInteger('dr')->nullable();          // Ahrefs Domain Rating 0-100
            $table->unsignedTinyInteger('spam_score')->nullable();  // Moz Spam Score 0-100 %
            $table->unsignedTinyInteger('performance')->nullable(); // PageSpeed score 0-100
            $table->unsignedInteger('traffic')->nullable();         // monthly organic visits
            $table->decimal('price', 10, 2)->nullable();
            $table->string('link_type', 10)->nullable();            // dofollow | nofollow
            $table->string('status', 10)->default('cold');          // hot | warm | cold
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'domain']);
            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'category']);
            $table->index(['user_id', 'niche']);
            $table->index(['user_id', 'price']);
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('subject', 200);
            $table->longText('body'); // cleaned HTML with {{placeholders}}
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('contacts');
    }
};
