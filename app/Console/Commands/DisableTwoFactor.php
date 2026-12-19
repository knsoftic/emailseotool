<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\User;
use App\Services\Auth\TwoFactor;
use Illuminate\Console\Command;

/**
 * Turns off two-factor login for an admin or user who lost their phone and
 * their recovery codes. Run on the server; the panel offers the same for
 * users (admin panel, user page).
 */
class DisableTwoFactor extends Command
{
    protected $signature = 'two-factor:off {email : Login email of the account} {--admin : The account is an admin, not a user}';

    protected $description = 'Turn off two-factor login for one admin or user';

    public function handle(TwoFactor $twoFactor): int
    {
        $email = (string) $this->argument('email');
        $model = $this->option('admin') ? Admin::class : User::class;
        $kind = $this->option('admin') ? 'admin' : 'user';

        $account = $model::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();
        if ($account === null) {
            $this->error("No {$kind} with the email {$email}.".($this->option('admin') ? '' : ' For an admin add --admin.'));

            return self::FAILURE;
        }

        if (! $account->hasTwoFactor()) {
            $this->info("Two-factor login is already off for {$account->email}.");

            return self::SUCCESS;
        }

        $twoFactor->disable($account);
        $this->info("Two-factor login turned off for {$kind} {$account->email}. They sign in with their password now.");

        return self::SUCCESS;
    }
}
