<?php

namespace App\Services\Mail;

use App\Models\EmailAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Enforces a user's daily sending limit (shared by all their mailboxes). Each
 * recipient counts as one email. The counter starts again at midnight (app timezone).
 */
class SendLimiter
{
    /**
     * Asks to send one message to $recipients recipients from the mailbox that logged
     * in as $login. When allowed, the emails are counted straight away.
     *
     * @return array{allowed: bool, message: string}
     */
    /**
     * The mailbox of a login: the webmail logs in as "user@domain*webmail" (Dovecot
     * master user), which still counts for user@domain.
     */
    public static function mailboxOf(string $login): string
    {
        return strtolower(trim(Str::before($login, (string) config('webmail.master_separator', '*'))));
    }

    public function attempt(string $login, int $recipients): array
    {
        $account = EmailAccount::with('user')->where('email', self::mailboxOf($login))->first();

        if ($account === null) {
            // Not one of our mailboxes (Dovecot already checked the login).
            return ['allowed' => true, 'message' => ''];
        }

        $user = $account->user;

        if (! $user->canLogIn() || ! $account->is_active || ! $account->smtp_enabled) {
            return ['allowed' => false, 'message' => 'This account is not allowed to send email.'];
        }

        $limit = (int) $user->daily_send_limit;
        if ($limit <= 0) {
            return ['allowed' => false, 'message' => 'Sending email is turned off for this account.'];
        }

        $recipients = max(1, $recipients);
        $today = today()->toDateString();

        return DB::transaction(function () use ($user, $limit, $recipients, $today) {
            DB::table('mail_send_counters')->insertOrIgnore([
                'user_id' => $user->id,
                'day' => $today,
                'sent' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $row = DB::table('mail_send_counters')
                ->where('user_id', $user->id)
                ->where('day', $today)
                ->lockForUpdate()
                ->first();

            $sent = (int) $row->sent;
            if ($sent + $recipients > $limit) {
                $left = max(0, $limit - $sent);

                return ['allowed' => false, 'message' => $left === 0
                    ? "Daily sending limit of {$limit} emails reached. Sending is possible again tomorrow."
                    : "This email has {$recipients} recipients but only {$left} of today's {$limit} emails are left."];
            }

            DB::table('mail_send_counters')->where('id', $row->id)->update([
                'sent' => $sent + $recipients,
                'updated_at' => now(),
            ]);

            return ['allowed' => true, 'message' => ''];
        });
    }

    /** Emails counted against the user's limit today. */
    public function usedToday(User $user): int
    {
        return (int) DB::table('mail_send_counters')
            ->where('user_id', $user->id)
            ->where('day', today()->toDateString())
            ->value('sent');
    }
}
