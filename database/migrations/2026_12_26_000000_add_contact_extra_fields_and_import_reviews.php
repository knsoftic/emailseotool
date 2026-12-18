<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - contacts.extra: the user's own fields on a contact ("Payment" => "PayPal").
 * - contact_imports: an uploaded file waiting for review: the system has read
 *   it and guessed its columns; the user checks and edits it before the
 *   contacts are saved. Removed once imported (or replaced by the next upload).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->json('extra')->nullable()->after('notes');
        });

        Schema::create('contact_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('filename', 200)->nullable();
            $table->string('kind', 10)->default('table'); // table | lines (free text)
            $table->boolean('has_header')->default(true);
            $table->boolean('update_existing')->default(false);
            $table->longText('rows');   // the cells as read from the file (JSON)
            $table->json('columns');    // per column: the field it is saved as
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_imports');
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('extra');
        });
    }
};
