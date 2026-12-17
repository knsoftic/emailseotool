<?php

namespace Database\Factories;

use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\User;
use App\Support\MailboxPassword;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EmailAccount>
 */
class EmailAccountFactory extends Factory
{
    protected static ?string $passwordHash;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'domain_id' => Domain::factory(),
            'local_part' => Str::lower(fake()->unique()->bothify('box??##')),
            'quota_mb' => 512,
            'is_active' => true,
            'imap_enabled' => true,
            'smtp_enabled' => true,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (EmailAccount $account) {
            $account->email ??= $account->local_part.'@'.$account->domain->name;
            $account->password_hash ??= static::$passwordHash ??= MailboxPassword::hash('password');
        });
    }
}
