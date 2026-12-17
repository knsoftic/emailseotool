<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Creates the first admin account (users cannot self-register).
     */
    public function run(): void
    {
        $email = config('admin.email');

        if (User::where('email', $email)->exists()) {
            $this->command?->info("Admin {$email} already exists, skipping.");

            return;
        }

        $password = config('admin.password') ?: Str::password(12, symbols: false);

        User::create([
            'name' => config('admin.name'),
            'email' => $email,
            'password' => $password,
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->command?->info("Admin created: {$email}");

        if (! config('admin.password')) {
            $this->command?->warn("ADMIN_PASSWORD was not set, generated password: {$password}");
        }
    }
}
