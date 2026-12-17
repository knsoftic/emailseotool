<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admins get their own table and login (guard "admin").
 * Admins that used to live in `users` (role = admin) are moved here with the
 * same password, and the `users.role` column is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('super_admin');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        if (! Schema::hasColumn('users', 'role')) {
            return;
        }

        DB::transaction(function () {
            $admins = DB::table('users')->where('role', 'admin')->get();

            foreach ($admins as $admin) {
                DB::table('admins')->insert([
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'password' => $admin->password,
                    'is_active' => $admin->is_active,
                    'created_at' => $admin->created_at,
                    'updated_at' => now(),
                ]);
            }

            DB::table('users')->whereIn('id', $admins->pluck('id'))->delete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('user')->after('password');
        });

        foreach (DB::table('admins')->get() as $admin) {
            if (DB::table('users')->where('email', $admin->email)->doesntExist()) {
                DB::table('users')->insert([
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'password' => $admin->password,
                    'role' => 'admin',
                    'is_active' => $admin->is_active,
                    'created_at' => $admin->created_at,
                    'updated_at' => now(),
                ]);
            }
        }

        Schema::dropIfExists('admins');
    }
};
