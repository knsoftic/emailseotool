<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles the admin manages (Admin > Roles): what a user with the role may do,
 * and what they see of the users who belong to them. users.role holds the
 * role's key; "user" is an ordinary user and has no row here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('name', 40)->unique();
            $table->string('description')->nullable();
            $table->json('permissions');
            $table->timestamps();
        });

        // The role that exists already, with exactly what it could do and see until now.
        DB::table('roles')->insert([
            'key' => 'requester',
            'name' => 'Teacher',
            'description' => 'Asks for new users and mailboxes, and shares templates with their users.',
            'permissions' => json_encode(['users.request', 'mailboxes.request', 'templates.share', 'team.email', 'team.mailboxes']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('users')->whereNotIn('role', ['user', 'requester'])->update(['role' => 'user']);
        Schema::dropIfExists('roles');
    }
};
