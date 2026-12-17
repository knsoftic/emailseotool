<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Creates the first super admin (admin panel login) from the ADMIN_* settings.
     */
    public function run(): void
    {
        $email = config('admin.email');

        if (Admin::where('email', $email)->exists()) {
            $this->command?->info("Admin {$email} already exists, skipping.");

            return;
        }

        $password = config('admin.password') ?: Str::password(12, symbols: false);

        Admin::create([
            'name' => config('admin.name'),
            'email' => $email,
            'password' => $password,
            'role' => Admin::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->command?->info("Admin created: {$email}");

        if (! config('admin.password')) {
            $this->command?->warn("ADMIN_PASSWORD was not set, generated password: {$password}");
        }
    }
}
