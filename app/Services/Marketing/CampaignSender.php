<?php

namespace App\Services\Marketing;

use App\Models\Campaign;
use App\Models\CampaignFollowUp;
use App\Models\CampaignRecipient;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Notifications\CampaignFinished;
use App\Services\Mail\SendLimiter;
use App\Services\Webmail\ComposedMail;
use App\Services\Webmail\MailSender;
use App\Services\Webmail\MailStore;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\WebmailException;
use App\Support\SystemMail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Throwable;

/**
 * Sends the campaign emails that are due (run every minute by campaigns:send).
 *
 * Each campaign sends at its own speed (emails an hour), from its mailboxes
 * (several: each email from one of them, in turn, in random order), through
 * the same mail server path as the webmail: the mail server's answer
 * decides whether an email counts as sent. The user's daily sending limit is
 * respected; when it is used up, the campaign waits for the next day.
 */
class CampaignSender
{
    /** Waiting time after the mail server did not answer. */
    private const RETRY_MINUTES = 5;

    public function __construct(
        private readonly MailSender $sender,
        private readonly MailStoreFactory $stores,
        private readonly TemplateRenderer $renderer,
        private readonly SendLimiter $limiter,
    ) {}

    /**
     * Sends what is due now, for at most $seconds.
     *
     * @return array{campaigns: int, sent: int, failed: int}
     */
    public function run(int $seconds = 50): array
    {
        $stats = ['campaigns' => 0, 'sent' => 0, 'failed' => 0];
        $deadline = microtime(true) + $seconds;

        $due = Campaign::query()
            ->whereIn('status', [Campaign::STATUS_SCHEDULED, Campaign::STATUS_SENDING])
            ->where(fn ($q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('next_send_at')->orWhere('next_send_at', '<=', now()))
            ->orderByRaw('next_send_at is null desc')
            ->orderBy('next_send_at')
            ->limit(50)
            ->get();

        foreach ($due as $campaign) {
            if (microtime(true) > $deadline) {
                break;
            }

            try {
                $result = $this->sendDue($campaign);
            } catch (Throwable $e) {
                // One broken campaign must not stop the others.
                Log::error('Campaign sending failed.', ['campaign' => $campaign->id, 'error' => $e->getMessage()]);
                $this->wait($campaign, 'Sending stopped for a moment because of an error. It is tried again in a few minutes.', now()->addMinutes(self::RETRY_MINUTES));

                continue;
            }

            $stats['campaigns']++;
            $stats['sent'] += $result['sent'];
            $stats['failed'] += $result['failed'];
        }

        return $stats;
    }

    /**
     * Sends this campaign's next emails (as many as its speed allows in a minute).
     *
     * @return array{sent: int, failed: int}
     */
    public function sendDue(Campaign $campaign): array
    {
        $done = ['sent' => 0, 'failed' => 0];
        $campaign->loadMissing('user', 'followUps');
        $user = $campaign->user;
        $accounts = $campaign->sendingAccounts()->filter(fn (EmailAccount $a) => $a->user_id === $user->id)->values();

        if (! $campaign->recipients()->where('status', 'pending')->exists()) {
            $this->complete($campaign);

            return $done;
        }

        // Mailboxes that can send now; the others are left out until they can again.
        $usable = $accounts->filter(fn (EmailAccount $a) => $a->canSend())->values();
        $only = $accounts->count() === 1 ? $accounts->first() : null;

        $stop = match (true) {
            ! $user->canLogIn() => 'Your account cannot send email right now (disabled or expired).',
            $accounts->isEmpty() => 'The mailbox of this campaign no longer exists. Cancel the campaign and make a new one.',
            $only !== null && (! $only->is_active || ($only->domain !== null && ! $only->domain->is_active)) => "The mailbox {$only->email} is disabled. The campaign continues when it is enabled again (Resume).",
            $only !== null && ! $only->smtp_enabled => "Sending is turned off for {$only->email} (SMTP access). Please ask the administrator, then press Resume.",
            $usable->isEmpty() => 'None of the mailboxes of this campaign can send right now (disabled, or SMTP access is off). It continues when one can again (Resume).',
            (int) $user->daily_send_limit <= 0 => 'Sending email is turned off for your account. Please ask the administrator, then press Resume.',
            default => null,
        };
        if ($stop !== null) {
            $campaign->update(['status' => Campaign::STATUS_PAUSED, 'notice' => $stop]);

            return $done;
        }

        $limit = (int) $user->daily_send_limit;
        $left = $limit - $this->limiter->usedToday($user);
        if ($left <= 0) {
            $this->waitForTomorrow($campaign, $limit);

            return $done;
        }

        $batch = min($left, max(1, intdiv($campaign->per_hour, 60)));

        // Emails each mailbox already sent for this campaign: the next one goes
        // from a mailbox that sent the fewest (random among those).
        $sentBy = $campaign->recipients()->whereNotNull('email_account_id')
            ->selectRaw('email_account_id, count(*) as total')->groupBy('email_account_id')
            ->pluck('total', 'email_account_id')->map(fn ($n) => (int) $n)->all();

        /** @var array<int, MailStore> $open */
        $open = [];
        $lastError = '';

        $campaign->forceFill([
            'status' => Campaign::STATUS_SENDING,
            'started_at' => $campaign->started_at ?? now(),
        ]);

        try {
            $recipients = $campaign->recipients()->where('status', 'pending')->with('contact')->orderBy('id')->limit($batch)->get();

            foreach ($recipients as $recipient) {
                [$account, $store] = $this->pickMailbox($usable, $sentBy, $open, $lastError);
                if ($account === null) {
                    $this->wait($campaign, 'The mail server did not answer: '.$lastError.' Trying again in '.self::RETRY_MINUTES.' minutes.', now()->addMinutes(self::RETRY_MINUTES));

                    return $done;
                }

                $outcome = $this->sendOne($campaign, $recipient, $account, $store);
                if (in_array($outcome, ['sent', 'failed'], true)) {
                    $sentBy[$account->id] = ($sentBy[$account->id] ?? 0) + 1;
                }

                if ($outcome === 'sent') {
                    $done['sent']++;
                } elseif ($outcome === 'failed') {
                    $done['failed']++;
                } elseif ($outcome === 'limit') {
                    $this->waitForTomorrow($campaign, $limit);

                    return $done;
                } elseif ($outcome === 'server') {
                    $this->wait($campaign, 'The mail server did not take the last email: '.$recipient->error.' Trying again in '.self::RETRY_MINUTES.' minutes.', now()->addMinutes(self::RETRY_MINUTES));

                    return $done;
                }
            }
        } finally {
            foreach ($open as $store) {
                $store->close();
            }
        }

        if (! $campaign->recipients()->where('status', 'pending')->exists()) {
            $this->complete($campaign);

            return $done;
        }

        // The next emails after the chosen pause (a few seconds early, so the
        // every-minute run does not skip a minute).
        $campaign->forceFill([
            'notice' => null,
            'next_send_at' => now()->addSeconds(max(55, $campaign->interval() * $batch - 5)),
        ])->save();

        return $done;
    }

    /**
     * The mailbox for the next email: among the usable ones that sent the
     * fewest emails of this campaign, a random one. A mailbox whose
     * connection fails is left out for this run.
     *
     * @param  Collection<int, EmailAccount>  $usable
     * @param  array<int, int>  $sentBy
     * @param  array<int, MailStore>  $open
     * @return array{0: ?EmailAccount, 1: ?MailStore}
     */
    private function pickMailbox(Collection &$usable, array $sentBy, array &$open, string &$lastError): array
    {
        while ($usable->isNotEmpty()) {
            $fewest = $usable->min(fn (EmailAccount $a) => $sentBy[$a->id] ?? 0);
            $account = $usable->filter(fn (EmailAccount $a) => ($sentBy[$a->id] ?? 0) === $fewest)->random();

            if (isset($open[$account->id])) {
                return [$account, $open[$account->id]];
            }

            try {
                return [$account, $open[$account->id] = $this->stores->open($account)];
            } catch (WebmailException $e) {
                $lastError = $e->getMessage();
                $usable = $usable->reject(fn (EmailAccount $a) => $a->id === $account->id)->values();
            }
        }

        return [null, null];
    }

    /**
     * The email for one recipient, filled in from the contact.
     */
    public function compose(Campaign $campaign, CampaignRecipient $recipient, EmailAccount $account): ComposedMail
    {
        return $this->mail($campaign, $recipient, $account, $campaign->body);
    }

    /**
     * A follow-up for one recipient: the follow-up's text under "Re:" and the
     * first email's subject, answering the last email sent to them, so it
     * shows in the same conversation.
     */
    public function composeFollowUp(Campaign $campaign, CampaignRecipient $recipient, EmailAccount $account, CampaignFollowUp $followUp): ComposedMail
    {
        $thread = $recipient->threadMessageIds();

        return $this->mail($campaign, $recipient, $account, $followUp->body, reply: true, inReplyTo: end($thread) ?: null, references: $thread);
    }

    /**
     * @param  list<string>  $references
     */
    private function mail(Campaign $campaign, CampaignRecipient $recipient, EmailAccount $account, string $body, bool $reply = false, ?string $inReplyTo = null, array $references = []): ComposedMail
    {
        $contact = $recipient->contact;
        $template = new EmailTemplate(['subject' => $campaign->subject, 'body' => $body]);
        $rendered = $this->renderer->render($template, $contact, $campaign->user);

        $unsubscribe = route('marketing.unsubscribe', $recipient->token);
        $html = $rendered['html']
            .'<p style="margin-top:28px;font-size:12px;color:#888888;">If you would rather not get emails from me, '
            .'<a href="'.e($unsubscribe).'" style="color:#888888;">unsubscribe here</a>.</p>';

        $name = trim((string) $contact?->contact_name);
        $subject = trim(preg_replace('/\s+/', ' ', $rendered['subject']) ?? $rendered['subject']);
        if ($reply && ! preg_match('/^re:/i', $subject)) {
            $subject = 'Re: '.$subject;
        }

        return new ComposedMail(
            from: $account,
            to: [new Address($recipient->email, $name !== '' ? Str::limit($name, 60, '') : '')],
            cc: [],
            bcc: [],
            subject: $subject,
            html: $html,
            inReplyTo: $inReplyTo,
            references: $references,
            headers: [
                'List-Unsubscribe' => '<'.$unsubscribe.'>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ],
        );
    }

    /**
     * @return string sent | failed | skipped | limit | server
     */
    private function sendOne(Campaign $campaign, CampaignRecipient $recipient, EmailAccount $account, MailStore $store): string
    {
        $contact = $recipient->contact;

        if ($contact === null) {
            $recipient->update(['status' => 'cancelled', 'error' => 'The contact was deleted before this email was sent.']);

            return 'skipped';
        }
        if ($contact->unsubscribed_at !== null) {
            $recipient->update(['status' => 'unsubscribed', 'unsubscribed_at' => $contact->unsubscribed_at, 'error' => 'Unsubscribed before this email was sent.']);

            return 'skipped';
        }

        $recipient->attempts++;

        try {
            $result = $this->sender->send($this->compose($campaign, $recipient, $account), $store);
        } catch (WebmailException $e) {
            $message = $e->getMessage();

            if (str_contains(strtolower($message), 'sending limit') || str_contains($message, "of today's")) {
                $recipient->attempts--;
                $recipient->save();

                return 'limit';
            }

            // The mail server was not reachable: try again later, a few times.
            if (str_contains($message, 'did not answer') || str_contains($message, 'did not confirm') || str_contains($message, 'refused the webmail login')) {
                $recipient->fill(['error' => Str::limit($message, 290)]);
                if ($recipient->attempts >= CampaignRecipient::MAX_ATTEMPTS) {
                    $recipient->status = 'failed';
                }
                $recipient->save();

                return $recipient->status === 'failed' ? 'failed' : 'server';
            }

            // The mail server refused this address or email.
            $recipient->fill(['status' => 'failed', 'email_account_id' => $account->id, 'error' => Str::limit($message, 290)])->save();

            return 'failed';
        }

        // With follow-ups, the first one is due after its wait (if no reply comes first).
        $firstFollowUp = $campaign->followUpAt(1);

        $recipient->fill([
            'status' => 'sent',
            'email_account_id' => $account->id,
            'message_id' => Str::limit($result->messageId, 250, ''),
            'sent_at' => now(),
            'error' => $result->warning !== null ? Str::limit($result->warning, 290) : null,
            'next_follow_up_at' => $firstFollowUp !== null ? now()->addDays($firstFollowUp->wait_days) : null,
        ])->save();

        return 'sent';
    }

    private function complete(Campaign $campaign): void
    {
        $campaign->forceFill([
            'status' => Campaign::STATUS_COMPLETED,
            'completed_at' => now(),
            'next_send_at' => null,
            'notice' => null,
        ])->save();

        $user = $campaign->user;
        if ($user !== null && $user->wantsEmail('campaigns')) {
            SystemMail::send($user, new CampaignFinished($campaign));
        }
    }

    private function wait(Campaign $campaign, string $notice, \DateTimeInterface $until): void
    {
        $campaign->forceFill(['notice' => Str::limit($notice, 290), 'next_send_at' => $until])->save();
    }

    private function waitForTomorrow(Campaign $campaign, int $limit): void
    {
        $this->wait($campaign, "Your daily sending limit of {$limit} emails is used up. Sending continues tomorrow.", today()->addDay()->addMinutes(2));
    }
}
