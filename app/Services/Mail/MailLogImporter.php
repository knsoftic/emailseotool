<?php

namespace App\Services\Mail;

use App\Models\EmailAccount;
use App\Models\EmailLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Reads new lines of the Postfix log and records the real result of every email
 * in email_logs: one row per message, direction and recipient.
 *
 *  - out: mail sent by one of our mailboxes (SMTP login), with the remote server's answer
 *         (sent, queued = deferred and retried, bounced, failed = refused by us).
 *  - in:  mail delivered into one of our mailboxes (received).
 *
 * Safe to run again over the same lines: rows are matched by queue ID, so a reset
 * position only rewrites the same results. Handles log rotation (file.1).
 */
class MailLogImporter
{
    public const CURSOR_KEY = 'mail-log:cursor';

    public const LAST_RUN_KEY = 'mail-log:last-run';

    /** Postfix keeps a message at most 5 days; remember its details a bit longer. */
    private const STATE_TTL_SECONDS = 6 * 86400;

    /** @var array<string, array<string, mixed>> */
    private array $states = [];

    /** @var array<string, true> */
    private array $dirty = [];

    /** @var array<string, int|null> */
    private array $accounts = [];

    public function __construct(private readonly PostfixLogParser $parser) {}

    /**
     * @return array{lines: int, events: int, logs: int}
     *
     * @throws MailServerException
     */
    public function import(string $file, int $maxBytes = 50 * 1048576): array
    {
        clearstatcache();

        if (! is_file($file) || ! is_readable($file)) {
            throw new MailServerException("The mail log {$file} does not exist or cannot be read by this user.");
        }

        $stats = ['lines' => 0, 'events' => 0, 'logs' => 0];
        $cursor = Cache::get(self::CURSOR_KEY, ['inode' => null, 'offset' => 0]);
        $inode = $this->inode($file);
        $offset = (int) $cursor['offset'];

        if ($cursor['inode'] !== null && $cursor['inode'] !== $inode) {
            // The log was rotated: finish the old file first (logrotate keeps it as file.1).
            $previous = $file.'.1';
            if (is_file($previous) && is_readable($previous) && $this->inode($previous) === $cursor['inode']) {
                $this->read($previous, $offset, $maxBytes, $stats);
            }
            $offset = 0;
        } elseif ((int) filesize($file) < $offset) {
            $offset = 0; // truncated
        }

        $offset = $this->read($file, $offset, $maxBytes, $stats);
        $this->saveStates();

        Cache::forever(self::CURSOR_KEY, ['inode' => $inode, 'offset' => $offset]);

        return $stats;
    }

    /**
     * Applies one parsed event. Returns how many email_logs rows it wrote.
     *
     * @param  array<string, mixed>  $event
     */
    public function apply(array $event): int
    {
        $queueId = $event['queue_id'];
        $state = $this->state($queueId);

        switch ($event['type']) {
            case 'auth':
                $state['sasl'] = $event['sasl_username'];
                break;
            case 'message-id':
                $state['message_id'] = Str::limit($event['message_id'], 250, '');
                break;
            case 'subject':
                $state['subject'] = $event['subject'];
                break;
            case 'from':
                $state['from'] = $event['from'];
                break;
            case 'delivery':
                return $this->delivery($event, $state);
            case 'expired':
                return $this->expired($event, $state);
            case 'reject':
                $sender = $this->account($state['sasl'] ?? null);
                if ($sender === null) {
                    return 0;
                }
                $state['from'] ??= $event['from'];
                $this->write(EmailLog::DIRECTION_OUT, $sender, $event, $state, EmailLog::STATUS_FAILED, $event['response']);

                return 1;
            default:
                return 0;
        }

        $this->states[$queueId] = $state;
        $this->dirty[$queueId] = true;

        return 0;
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $state
     */
    private function delivery(array $event, array $state): int
    {
        $written = 0;

        // Delivered into one of our mailboxes.
        if ($event['local'] && $event['status'] === 'sent' && ($recipient = $this->account($event['to'])) !== null) {
            $this->write(EmailLog::DIRECTION_IN, $recipient, $event, $state, EmailLog::STATUS_RECEIVED, null);
            $written++;
        }

        // Sent by one of our mailboxes. Only a real SMTP login counts as the sender:
        // a "from" address alone can be forged by anyone on the internet.
        $sender = $this->account($state['sasl'] ?? null);
        if ($sender !== null) {
            $status = match ($event['status']) {
                'sent' => EmailLog::STATUS_SENT,
                'bounced' => EmailLog::STATUS_BOUNCED,
                'deferred' => EmailLog::STATUS_QUEUED,
                default => null,
            };

            if ($status !== null) {
                $this->write(EmailLog::DIRECTION_OUT, $sender, $event, $state, $status, $event['response']);
                $written++;
            }
        }

        return $written;
    }

    /**
     * Postfix gave up on a message: every recipient still waiting becomes bounced.
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $state
     */
    private function expired(array $event, array $state): int
    {
        if ($this->account($state['sasl'] ?? null) === null) {
            return 0;
        }

        return EmailLog::where('queue_id', $event['queue_id'])
            ->where('direction', EmailLog::DIRECTION_OUT)
            ->where('status', EmailLog::STATUS_QUEUED)
            ->update([
                'status' => EmailLog::STATUS_BOUNCED,
                'smtp_response' => 'Not delivered in time: the receiving server kept refusing or did not answer.',
                'updated_at' => $event['time'],
            ]);
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $state
     */
    private function write(string $direction, int $accountId, array $event, array $state, string $status, ?string $response): void
    {
        $log = EmailLog::firstOrNew([
            'queue_id' => $event['queue_id'],
            'direction' => $direction,
            'to_email' => Str::limit($event['to'], 250, ''),
        ]);

        // A final result never goes back to "queued" (lines can be read twice).
        if ($log->exists && $status === EmailLog::STATUS_QUEUED && $log->status !== EmailLog::STATUS_QUEUED) {
            return;
        }

        /** @var CarbonImmutable $time */
        $time = $event['time'];

        $log->forceFill([
            'email_account_id' => $accountId,
            'message_id' => $state['message_id'] ?? $log->message_id,
            'from_email' => isset($state['from']) ? Str::limit($state['from'], 250, '') : $log->from_email,
            'subject' => $state['subject'] ?? $log->subject,
            'status' => $status,
            'smtp_response' => $response !== null ? Str::limit($response, 1000) : null,
        ]);

        $log->timestamps = false;
        if (! $log->exists) {
            $log->created_at = $time;
        }
        $log->updated_at = $time;
        $log->save();
    }

    /** ID of our mailbox with this address, or null. */
    private function account(?string $email): ?int
    {
        if ($email === null || $email === '') {
            return null;
        }
        $email = SendLimiter::mailboxOf($email);

        if (! array_key_exists($email, $this->accounts)) {
            $this->accounts[$email] = EmailAccount::where('email', $email)->value('id');
        }

        return $this->accounts[$email];
    }

    /**
     * @param  array{lines: int, events: int, logs: int}  $stats
     */
    private function read(string $file, int $offset, int $maxBytes, array &$stats): int
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            throw new MailServerException("The mail log {$file} cannot be opened.");
        }

        fseek($handle, $offset);
        $read = 0;

        while ($read < $maxBytes && ($line = fgets($handle)) !== false) {
            if (! str_ends_with($line, "\n")) {
                break; // half-written line: read it next time
            }

            $read += strlen($line);
            $stats['lines']++;

            $event = $this->parser->parse($line);
            if ($event !== null) {
                $stats['events']++;
                $stats['logs'] += $this->apply($event);
            }
        }

        fclose($handle);

        return $offset + $read;
    }

    /**
     * @return array<string, mixed>
     */
    private function state(string $queueId): array
    {
        if (! array_key_exists($queueId, $this->states)) {
            $this->states[$queueId] = Cache::get('mail-log:q:'.$queueId, []);
        }

        return $this->states[$queueId];
    }

    private function saveStates(): void
    {
        foreach (array_keys($this->dirty) as $queueId) {
            Cache::put('mail-log:q:'.$queueId, $this->states[$queueId], self::STATE_TTL_SECONDS);
        }

        $this->dirty = [];
    }

    protected function inode(string $file): int
    {
        return (int) @fileinode($file);
    }
}
