<?php

namespace App\Services\Marketing;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\EmailAccount;
use App\Services\Mail\SendLimiter;
use App\Services\Webmail\MailSender;
use App\Services\Webmail\MailStore;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\WebmailException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends the follow-ups that are due (run every minute with campaigns:send).
 *
 * A follow-up goes to a contact who has not replied, from the mailbox that
 * sent them the first email, as an answer to the last email (same
 * conversation). Just before, that mailbox's Inbox is checked for replies.
 * Follow-ups end on a reply, a bounce, an unsubscribe, when the campaign is
 * stopped, or after the last one. They count toward the daily sending limit.
 */
class FollowUpSender
{
    /** Waiting time after the mail server did not answer. */
    private const RETRY_MINUTES = 15;

    public function __construct(
        private readonly CampaignSender $campaigns,
        private readonly CampaignTracker $tracker,
        private readonly MailSender $sender,
        private readonly MailStoreFactory $stores,
        private readonly SendLimiter $limiter,
    ) {}

    /**
     * @return array{sent: int, failed: int, stopped: int}
     */
    public function run(int $seconds = 30): array
    {
        $stats = ['sent' => 0, 'failed' => 0, 'stopped' => $this->stopFinished()];
        $deadline = microtime(true) + $seconds;

        $due = $this->due()->get()->groupBy('campaign_id');
        if ($due->isEmpty()) {
            return $stats;
        }

        $campaigns = Campaign::with('user', 'followUps')->whereIn('id', $due->keys())->get()->keyBy('id');

        // Replies first: who answered since the last check gets no follow-up.
        $accountIds = $due->flatten()->pluck('email_account_id')->filter()->unique();
        foreach (EmailAccount::with('domain')->whereIn('id', $accountIds)->get() as $account) {
            try {
                $this->tracker->repliesFor($account, now()->subDays(CampaignTracker::DAYS));
            } catch (WebmailException $e) {
                Log::info('Follow-ups: replies not checked now.', ['account' => $account->email, 'error' => $e->getMessage()]);
            }
        }
        $stats['stopped'] += $this->stopFinished();

        /** @var array<int, MailStore> $open */
        $open = [];
        /** @var array<int, true> $userDone users who cannot send more now */
        $userDone = [];

        try {
            foreach ($due as $campaignId => $recipients) {
                $campaign = $campaigns->get($campaignId);
                if ($campaign === null || ! $campaign->followUpsRun() || isset($userDone[$campaign->user_id])) {
                    continue;
                }

                // At most the campaign's speed per minute, like its first emails.
                $batch = max(1, intdiv($campaign->per_hour, 60));
                foreach ($recipients->take($batch) as $recipient) {
                    if (microtime(true) > $deadline) {
                        return $stats;
                    }

                    $outcome = $this->sendOne($campaign, $recipient->fresh(['contact', 'emailAccount.domain']), $open);
                    match ($outcome) {
                        'sent' => $stats['sent']++,
                        'failed' => $stats['failed']++,
                        'stopped' => $stats['stopped']++,
                        default => null,
                    };
                    if ($outcome === 'limit') {
                        $userDone[$campaign->user_id] = true;
                        break;
                    }
                }
            }
        } finally {
            foreach ($open as $store) {
                $store->close();
            }
        }

        return $stats;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<CampaignRecipient> recipients whose next follow-up is due */
    private function due()
    {
        return CampaignRecipient::query()
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', now())
            ->whereIn('status', ['sent', 'delivered'])
            ->whereNull('follow_up_stopped')
            ->whereHas('campaign', fn ($q) => $q->whereIn('status', [Campaign::STATUS_SCHEDULED, Campaign::STATUS_SENDING, Campaign::STATUS_COMPLETED]))
            ->orderBy('next_follow_up_at')
            ->orderBy('id')
            ->limit(300);
    }

    /**
     * Ends the follow-ups of recipients who replied, bounced or unsubscribed,
     * and of stopped campaigns. Returns how many.
     */
    public function stopFinished(): int
    {
        $stopped = 0;
        $waiting = fn () => CampaignRecipient::query()->whereNotNull('next_follow_up_at');

        foreach (['replied' => 'replied', 'failed' => 'failed', 'unsubscribed' => 'unsubscribed', 'cancelled' => 'stopped'] as $status => $reason) {
            $stopped += $waiting()->where('status', $status)->update(['next_follow_up_at' => null, 'follow_up_stopped' => $reason, 'updated_at' => now()]);
        }

        $stopped += $waiting()->whereIn('campaign_id', Campaign::where('status', Campaign::STATUS_CANCELLED)->select('id'))
            ->update(['next_follow_up_at' => null, 'follow_up_stopped' => 'stopped', 'updated_at' => now()]);

        return $stopped;
    }

    /**
     * @param  array<int, MailStore>  $open
     * @return string sent | failed | stopped | wait | limit
     */
    private function sendOne(Campaign $campaign, ?CampaignRecipient $recipient, array &$open): string
    {
        if ($recipient === null || $recipient->next_follow_up_at === null || $recipient->follow_up_stopped !== null
            || ! in_array($recipient->status, ['sent', 'delivered'], true)) {
            return 'wait'; // changed meanwhile (e.g. a reply was just found)
        }

        $position = $recipient->follow_ups_sent + 1;
        $followUp = $campaign->followUpAt($position);
        if ($followUp === null) {
            $recipient->update(['next_follow_up_at' => null]);

            return 'wait';
        }

        $contact = $recipient->contact;
        if ($contact === null) {
            return $this->stop($recipient, 'error', 'The contact was deleted.');
        }
        if ($contact->unsubscribed_at !== null) {
            $recipient->update(['status' => 'unsubscribed', 'unsubscribed_at' => $recipient->unsubscribed_at ?? $contact->unsubscribed_at]);

            return $this->stop($recipient, 'unsubscribed');
        }

        $account = $recipient->emailAccount;
        $user = $campaign->user;
        if ($account === null || $account->user_id !== $user?->id) {
            return $this->stop($recipient, 'error', 'The mailbox that sent the first email no longer exists.');
        }

        // Cannot send right now: try again later, nothing is lost.
        if (! $user->canLogIn() || ! $account->canSend() || (int) $user->daily_send_limit <= 0) {
            $recipient->update(['next_follow_up_at' => now()->addHour()]);

            return 'wait';
        }
        if ($this->limiter->usedToday($user) >= (int) $user->daily_send_limit) {
            return 'limit';
        }

        try {
            $store = $open[$account->id] ??= $this->stores->open($account);
            $result = $this->sender->send($this->campaigns->composeFollowUp($campaign, $recipient, $account, $followUp), $store);
        } catch (WebmailException $e) {
            $message = $e->getMessage();

            if (str_contains(strtolower($message), 'sending limit') || str_contains($message, "of today's")) {
                return 'limit';
            }
            if (str_contains($message, 'did not answer') || str_contains($message, 'did not confirm') || str_contains($message, 'refused the webmail login')) {
                unset($open[$account->id]);
                $recipient->update(['next_follow_up_at' => now()->addMinutes(self::RETRY_MINUTES)]);

                return 'wait';
            }

            $this->stop($recipient, 'error', "Follow-up {$position} was refused: {$message}");

            return 'failed';
        } catch (Throwable $e) {
            Log::error('Follow-up sending failed.', ['recipient' => $recipient->id, 'error' => $e->getMessage()]);
            $recipient->update(['next_follow_up_at' => now()->addMinutes(self::RETRY_MINUTES)]);

            return 'wait';
        }

        $next = $campaign->followUpAt($position + 1);
        $recipient->update([
            'follow_ups_sent' => $position,
            'last_follow_up_at' => now(),
            'next_follow_up_at' => $next !== null ? now()->addDays($next->wait_days) : null,
            'thread_ids' => array_values(array_merge((array) $recipient->thread_ids, [Str::limit($result->messageId, 250, '')])),
        ]);

        return 'sent';
    }

    private function stop(CampaignRecipient $recipient, string $reason, ?string $error = null): string
    {
        $recipient->update(array_filter([
            'next_follow_up_at' => null,
            'follow_up_stopped' => $reason,
            'error' => $error !== null ? Str::limit($error, 290) : null,
        ], fn ($v, $k) => $v !== null || $k === 'next_follow_up_at', ARRAY_FILTER_USE_BOTH));

        return 'stopped';
    }
}
