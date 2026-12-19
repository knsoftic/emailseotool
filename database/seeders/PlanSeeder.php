<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * The five starting plans, Free being the default for new users:
 *
 *   php artisan db:seed --class=PlanSeeder --force
 *
 * Safe to run again: a plan whose name already exists is left as the admin
 * edited it, and the default only moves to Free when no plan is the default.
 * Prices and limits can be changed later under Admin > Plans.
 */
class PlanSeeder extends Seeder
{
    /** @var list<array<string, mixed>> */
    public const PLANS = [
        [
            'name' => 'Free',
            'description' => 'To try Hunario: one mailbox and a small contact list, with no end date.',
            'price' => 0,
            'storage_limit_mb' => 500,
            'daily_send_limit' => 20,
            'mailbox_limit' => 1,
            'contact_limit' => 100,
            'duration_days' => null,
        ],
        [
            'name' => 'Starter',
            'description' => 'For a student or freelancer starting outreach.',
            'price' => 1500,
            'storage_limit_mb' => 2048,
            'daily_send_limit' => 100,
            'mailbox_limit' => 1,
            'contact_limit' => 1000,
            'duration_days' => 30,
        ],
        [
            'name' => 'Pro',
            'description' => 'For steady outreach from a few mailboxes.',
            'price' => 3500,
            'storage_limit_mb' => 5120,
            'daily_send_limit' => 300,
            'mailbox_limit' => 3,
            'contact_limit' => 5000,
            'duration_days' => 30,
        ],
        [
            'name' => 'Business',
            'description' => 'For a small team with several mailboxes.',
            'price' => 7500,
            'storage_limit_mb' => 15360,
            'daily_send_limit' => 750,
            'mailbox_limit' => 10,
            'contact_limit' => 20000,
            'duration_days' => 30,
        ],
        [
            'name' => 'Agency',
            'description' => 'For agencies: many mailboxes and no contact limit.',
            'price' => 15000,
            'storage_limit_mb' => 51200,
            'daily_send_limit' => 2000,
            'mailbox_limit' => 25,
            'contact_limit' => null,
            'duration_days' => 30,
        ],
    ];

    public function run(): void
    {
        foreach (self::PLANS as $data) {
            $exists = Plan::query()->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->exists();
            if ($exists) {
                $this->command?->line("  {$data['name']}: already there, left as it is");

                continue;
            }

            Plan::create($data);
            $this->command?->line("  {$data['name']}: created");
        }

        if (Plan::default() === null) {
            $free = Plan::query()->whereRaw('lower(name) = ?', ['free'])->first();
            $free?->makeDefault();
            $this->command?->line('  Free is now the default plan for new users');
        }
    }
}
