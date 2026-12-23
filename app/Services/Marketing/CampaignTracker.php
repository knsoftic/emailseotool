<?php

namespace App\Services\Marketing;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\WebmailException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Finds out what happened to campaign emails after they were sent
 * (campaigns:track, every few minutes):
 *
 * - delivered / bounced: from the mail server's log (email_logs, written by
 *   mail:import-log), matched by Message-ID;
 * - replied: answers in the Inbox of the mailbox the email went out from
 *   (each recipient keeps it: a campaign can send from several), matched by the
 *   In-Reply-To / References headers, or by the sender's address. Automatic
 *   answers (out of office) do not count.
 */
class CampaignTracker
{
    /** Emails older than this are no longer followed. */
    public const DAYS = 30;

    public function __construct(private readonly MailStoreFactory $stores) {}

    /** @return array{delivered: int, failed: int, replied: int} */
    public function run(): array
    {
        $deliveries = $this->deliveries();

        return $deliveries + ['replied' => $this->replies()];
    }

    /**
     * Sent emails that the receiving server took (delivered) or refused (failed).
     *
     * @return array{delivered: int, failed: int}
     */
    public function deliveries(): array
    {
        $stats = ['delivered' => 0, 'failed' => 0];

        CampaignRecipient::query()
            ->where('status', 'sent')
            ->whereNotNull('message_id')
            ->where('sent_at', '>=', now()->subDays(self::DAYS))
            ->chunkById(200, function ($recipients) use (&$stats) {
                $logs = EmailLog::query()
                    ->where('direction', EmailLog::DIRECTION_OUT)
                    ->whereIn('message_id', $recipients->pluck('message_id')->all())
                    ->whereIn('status', [EmailLog::STATUS_SENT, EmailLog::STATUS_BOUNCED, EmailLog::STATUS_FAILED])
                    ->orderBy('id')
                    ->get()
                    ->groupBy('message_id');

                foreach ($recipients as $recipient) {
                    $log = $logs->get($recipient->message_id)?->first(fn (EmailLog $l) => strtolower((string) $l->to_email) === $recipient->email)
                        ?? $logs->get($recipient->message_id)?->last();
                    if ($log === null) {
                        continue;
                    }

                    if ($log->status === EmailLog::STATUS_SENT) {
                        $recipient->update(['status' => 'delivered', 'delivered_at' => $log->updated_at, 'error' => null]);
                        $stats['delivered']++;
                    } else {
                        $recipient->update([
                            'status' => 'failed',
                            'error' => Str::limit('Not delivered: '.($log->smtp_response ?: 'the receiving server refused it.'), 290),
                        ] + self::endFollowUps($recipient, 'failed'));
                        $stats['failed']++;
                    }
                }
            });

        return $stats;
    }

    /** Answers found in the mailboxes that sent campaign emails. */
    public function replies(): int
    {
        $since = now()->subDays(self::DAYS);
        $found = 0;

        $sent = CampaignRecipient::query()->whereIn('status', ['sent', 'delivered'])->where(fn ($q) => $this->recent($q, $since));
        $accountIds = (clone $sent)->whereNotNull('email_account_id')->distinct()->pluck('email_account_id')
            // Emails without their mailbox noted (sent before it was): the campaign's mailbox.
            ->merge(Campaign::query()->whereNotNull('email_account_id')
                ->whereIn('id', (clone $sent)->whereNull('email_account_id')->select('campaign_id'))
                ->pluck('email_account_id'))
            ->unique()->values();

        foreach (EmailAccount::with('domain')->whereIn('id', $accountIds)->get() as $account) {
            try {
                $found += $this->repliesFor($account, $since);
            } catch (WebmailException $e) {
                Log::info('Campaign replies: mailbox not readable now.', ['account' => $account->email, 'error' => $e->getMessage()]);
            }
        }

        return $found;
    }

    public function repliesFor(EmailAccount $account, Carbon $since): int
    {
        $waiting = CampaignRecipient::query()
            ->where(fn ($q) => $q->where('email_account_id', $account->id)
                ->orWhere(fn ($old) => $old->whereNull('email_account_id')
                    ->whereIn('campaign_id', Campaign::where('email_account_id', $account->id)->select('id'))))
            ->whereIn('status', ['sent', 'delivered'])
            ->where(fn ($q) => $this->recent($q, $since))
            ->get();

        if ($waiting->isEmpty() || ! $account->is_active) {
            return 0;
        }

        // Every email of the conversation counts: the first one and its follow-ups.
        $byMessageId = collect();
        foreach ($waiting as $r) {
            foreach ($r->threadMessageIds() as $id) {
                $byMessageId->put(strtolower($id), $r);
            }
        }
        $byEmail = $waiting->groupBy('email');
        $from = $waiting->min('sent_at')->copy()->subDay();

        $store = $this->stores->open($account);
        try {
            $headers = $store->recentHeaders('INBOX', $from, 500);
        } finally {
            $store->close();
        }

        $found = 0;
        foreach ($headers as $mail) {
            if ($mail['auto'] || preg_match('/^(mailer-daemon|postmaster)@/i', $mail['fromEmail'])) {
                continue;
            }

            $recipient = null;
            foreach (array_merge($mail['inReplyTo'], array_reverse($mail['references'])) as $id) {
                if (($match = $byMessageId->get(strtolower($id))) !== null) {
                    $recipient = $match;
                    break;
                }
            }

            // A reply without the headers (some mail apps): the same address wrote after our email.
            if ($recipient === null && $mail['fromEmail'] !== '') {
                $recipient = $byEmail->get($mail['fromEmail'])
                    ?->filter(fn ($r) => $mail['date'] === null || $r->sent_at <= $mail['date'])
                    ->sortByDesc('sent_at')
                    ->first();
            }

            if ($recipient === null || $recipient->status === 'replied') {
                continue;
            }

            $recipient->update([
                'status' => 'replied',
                'replied_at' => $mail['date'] !== null ? Carbon::instance($mail['date']) : now(),
                'reply_uid' => $mail['uid'],
                'reply_subject' => Str::limit($mail['subject'], 195, ''),
                'error' => null,
            ] + self::endFollowUps($recipient, 'replied'));
            $found++;
        }

        return $found;
    }

    /**
     * Emails sent in the last days: the first email, or a follow-up.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<CampaignRecipient>  $query
     */
    private function recent($query, Carbon $since): void
    {
        $query->where('sent_at', '>=', $since)->orWhere('last_follow_up_at', '>=', $since);
    }

    /**
     * No more follow-ups for this recipient (when some were still to come).
     *
     * @return array<string, mixed>
     */
    private static function endFollowUps(CampaignRecipient $recipient, string $reason): array
    {
        return $recipient->next_follow_up_at !== null ? ['next_follow_up_at' => null, 'follow_up_stopped' => $reason] : [];
    }
}
