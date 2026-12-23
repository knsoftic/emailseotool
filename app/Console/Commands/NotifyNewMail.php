<?php

namespace App\Console\Commands;

use App\Models\EmailAccount;
use App\Models\User;
use App\Notifications\NewMailWhileAway;
use App\Services\Webmail\MailStore;
use App\Services\Webmail\MailStoreFactory;
use App\Support\SystemMail;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * New emails in a user's mailboxes: one email to their (confirmed) login
 * email listing them. Each user chooses (Profile & Settings):
 * - away: only while they are away from the panel, at most one email every
 *   notify.new_mail_gap_minutes (run every five minutes);
 * - instant: every new email, right away (run every minute with --instant);
 * - off: never.
 * Each mailbox keeps the Inbox UIDNEXT up to which mail was announced or
 * seen (notified_uidnext).
 */
class NotifyNewMail extends Command
{
    protected $signature = 'notify:new-mail {--instant : Only the users who want every new email right away}';

    protected $description = 'Email users about new mail in their mailboxes (while away, or every email with --instant)';

    private const LISTED = 10;

    public function handle(MailStoreFactory $stores): int
    {
        if (! $stores->available()) {
            $this->info('The mail server is not connected: nothing to check.');

            return self::SUCCESS;
        }

        $sent = 0;
        $instant = (bool) $this->option('instant');
        $wantsInstant = fn ($q) => $q->where('notify_new_mail', true)->where('new_mail_mode', 'instant');

        User::query()
            ->where('is_active', true)
            ->whereHas('emailAccounts', fn ($q) => $q->where('is_active', true))
            // Each run takes its own users; users who turned it off are not looked at.
            ->when($instant, fn ($q) => $q->whereHas('settings', $wantsInstant))
            ->when(! $instant, fn ($q) => $q->whereDoesntHave('settings', fn ($s) => $s->where(
                fn ($w) => $w->where('notify_new_mail', false)->orWhereIn('new_mail_mode', ['instant', 'off'])
            )))
            ->with(['settings', 'emailAccounts' => fn ($q) => $q->with('domain')->where('is_active', true)->orderBy('email')])
            ->chunkById(50, function (Collection $users) use ($stores, $instant, &$sent) {
                foreach ($users as $user) {
                    $sent += (int) $this->checkUser($user, $stores, $instant);
                }
            });

        $this->info("{$sent} new-mail email(s) sent.");

        return self::SUCCESS;
    }

    private function checkUser(User $user, MailStoreFactory $stores, bool $instant): bool
    {
        $ownAddress = $user->emailAccounts->contains(fn (EmailAccount $a) => strcasecmp($a->email, (string) $user->email) === 0);
        $wants = $user->canLogIn() && $user->wantsEmail('new_mail') && $user->hasVerifiedEmail() && ! $ownAddress;
        // "Every new email": also while in the panel, and without waiting between emails.
        $online = ! $instant && $user->pageViews()->where('last_seen_at', '>=', now()->subMinutes((int) config('notify.away_after_minutes')))->exists();
        $waiting = ! $instant && $user->new_mail_notified_at !== null
            && $user->new_mail_notified_at->gt(now()->subMinutes((int) config('notify.new_mail_gap_minutes')));
        $ourAddress = strtolower((string) config('mail.from.address'));

        $emails = [];
        $advance = []; // account id => new notified_uidnext, saved once announced

        foreach ($user->emailAccounts as $account) {
            if ($stores->unavailableReason($account) !== null) {
                continue;
            }

            $store = null;
            try {
                $store = $stores->open($account);
                $status = $store->inboxStatus();
                $next = $status['uidnext'];
                $from = $account->notified_uidnext;

                // First look, a reset Inbox, nothing new, or nobody to tell: just remember where we are.
                if ($from === null || $next < $from || $next === $from || $online || ! $wants || $status['unseen'] === 0) {
                    $this->remember($account, $next);

                    continue;
                }
                if ($waiting) {
                    continue; // announced not long ago: these go in the next email
                }

                foreach ($this->newHeaders($store, $from, $ourAddress) as $header) {
                    $emails[] = [
                        'account' => $account->email,
                        'from' => $header['fromEmail'],
                        'subject' => $header['subject'] !== '' ? $header['subject'] : '(no subject)',
                        'date' => $header['date'],
                        'url' => route('mail.show', [$account->id, $header['uid'], 'folder' => 'INBOX']),
                    ];
                }
                $advance[$account->id] = $next;
            } catch (Throwable $e) {
                $this->warn("{$account->email}: {$e->getMessage()}");
            } finally {
                $store?->close();
            }
        }

        if ($emails === []) {
            foreach ($user->emailAccounts as $account) {
                if (isset($advance[$account->id])) {
                    $this->remember($account, $advance[$account->id]); // only automatic answers or our own emails
                }
            }

            return false;
        }

        usort($emails, fn ($a, $b) => ($b['date']?->getTimestamp() ?? 0) <=> ($a['date']?->getTimestamp() ?? 0));
        $listed = array_map(fn ($e) => [
            'account' => $e['account'], 'from' => $e['from'], 'subject' => $e['subject'], 'url' => $e['url'],
            'at' => $e['date'] !== null ? $user->localTime(Carbon::instance($e['date']))->format('d M, H:i') : null,
        ], array_slice($emails, 0, self::LISTED));

        if (! SystemMail::send($user, new NewMailWhileAway($listed, count($emails), away: ! $instant))) {
            return false; // tried again next time
        }

        foreach ($user->emailAccounts as $account) {
            if (isset($advance[$account->id])) {
                $this->remember($account, $advance[$account->id]);
            }
        }
        $user->forceFill(['new_mail_notified_at' => now()])->save();

        return true;
    }

    /**
     * Emails in the Inbox from UID $from on, without automatic answers and
     * the system's own emails.
     *
     * @return list<array{uid: int, fromEmail: string, subject: string, date: ?\DateTimeInterface}>
     */
    private function newHeaders(MailStore $store, int $from, string $ourAddress): array
    {
        return array_values(array_filter(
            $store->recentHeaders('INBOX', now()->subDays(3), 200),
            fn (array $h) => $h['uid'] >= $from && ! $h['auto'] && strtolower($h['fromEmail']) !== $ourAddress,
        ));
    }

    private function remember(EmailAccount $account, int $uidnext): void
    {
        if ($account->notified_uidnext !== $uidnext) {
            $account->forceFill(['notified_uidnext' => $uidnext])->save();
        }
    }
}
