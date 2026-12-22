<?php

namespace App\Console\Commands;

use App\Models\EmailAccount;
use App\Models\User;
use App\Notifications\PlanEnded;
use App\Notifications\PlanEnding;
use App\Notifications\StorageAlmostFull;
use App\Support\SystemMail;
use Illuminate\Console\Command;

/**
 * Daily emails to users: their account (plan) ends in a few days, it has
 * ended, or a mailbox is almost full. Each goes out once (sent_notifications).
 */
class SendAccountReminders extends Command
{
    protected $signature = 'notify:account';

    protected $description = 'Email users whose plan ends soon or has ended, or whose mailbox is almost full';

    public function handle(): int
    {
        $sent = 0;
        $days = (int) config('notify.plan_reminder_days');

        $ending = User::query()->with(['plan', 'settings'])->where('is_active', true)
            ->whereBetween('expires_at', [now(), now()->addDays($days)])->get();
        foreach ($ending as $user) {
            if ($user->wantsEmail('account')) {
                $sent += (int) SystemMail::once($user, 'plan-ending:'.$user->expires_at->format('Y-m-d H:i'), fn () => new PlanEnding);
            }
        }

        // Ended in the last 3 days (not older ones: no flood after a long pause).
        $ended = User::query()->with(['plan', 'settings'])->where('is_active', true)
            ->whereBetween('expires_at', [now()->subDays(3), now()])->get();
        foreach ($ended as $user) {
            if ($user->wantsEmail('account')) {
                $sent += (int) SystemMail::once($user, 'plan-ended:'.$user->expires_at->format('Y-m-d H:i'), fn () => new PlanEnded);
            }
        }

        $warnAt = (int) config('notify.storage_warning_percent');
        $accounts = EmailAccount::query()->with('user.settings')->where('is_active', true)
            ->where('quota_mb', '>', 0)->where('used_bytes', '>', 0)->get();
        foreach ($accounts as $account) {
            $percent = (int) floor($account->used_bytes * 100 / ($account->quota_mb * 1024 * 1024));
            $user = $account->user;
            if ($percent < $warnAt || $user === null || ! $user->canLogIn() || ! $user->wantsEmail('account')) {
                continue;
            }
            // At most once a month per mailbox.
            $sent += (int) SystemMail::once($user, 'storage-full:'.$account->id.':'.now()->format('Y-m'),
                fn () => new StorageAlmostFull($account, min($percent, 100)));
        }

        $this->info("{$sent} reminder email(s) sent.");

        return self::SUCCESS;
    }
}
