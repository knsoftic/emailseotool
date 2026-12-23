<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Roles for users, and account requests: a user with the "requester" role
 * asks for a new user with a mailbox; an admin approves it and the system
 * creates both with generated passwords.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 30)->default('user')->after('password'); // user | requester
        });

        Schema::create('account_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->string('username', 50);
            $table->string('email');
            $table->string('phone', 30)->nullable();
            $table->foreignId('domain_id')->nullable()->constrained()->nullOnDelete();
            $table->string('local_part', 64);
            $table->string('mailbox');
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // the user it created
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_requests');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
