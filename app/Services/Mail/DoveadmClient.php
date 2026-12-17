<?php

namespace App\Services\Mail;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Dovecot's doveadm HTTP API (listens on 127.0.0.1 only). Several commands go in
 * one request; each answer is ['ok' => true, 'data' => ...] or ['ok' => false, 'error' => exit code].
 *
 * Exit code 67 means "no such user" in doveadm.
 */
class DoveadmClient
{
    public const NO_SUCH_USER = 67;

    public function configured(): bool
    {
        return filled(config('mailserver.doveadm.url')) && filled(config('mailserver.doveadm.key'));
    }

    /**
     * @param  list<array{0: string, 1: array<string, mixed>}>  $commands  [command name, parameters]
     * @return list<array{ok: bool, data?: mixed, error?: int|string}>
     *
     * @throws MailServerException
     */
    public function run(array $commands): array
    {
        if (! $this->configured()) {
            throw new MailServerException('The Dovecot API is not set up (DOVEADM_API_URL and DOVEADM_API_KEY in .env).');
        }

        if ($commands === []) {
            return [];
        }

        $payload = [];
        foreach (array_values($commands) as $i => [$name, $parameters]) {
            $payload[] = [$name, (object) $parameters, 'c'.$i];
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'X-Dovecot-API '.base64_encode((string) config('mailserver.doveadm.key')),
            ])
                ->acceptJson()
                ->timeout((int) config('mailserver.doveadm.timeout', 10))
                ->post((string) config('mailserver.doveadm.url'), $payload)
                ->throw();
        } catch (ConnectionException $e) {
            throw new MailServerException('Dovecot API is not reachable: '.$e->getMessage(), 0, $e);
        } catch (RequestException $e) {
            $status = $e->response->status();

            throw new MailServerException($status === 401 || $status === 403
                ? 'Dovecot API refused the key (check DOVEADM_API_KEY).'
                : "Dovecot API answered with HTTP {$status}.", 0, $e);
        }

        $results = array_fill(0, count($payload), ['ok' => false, 'error' => 'no answer']);

        foreach ((array) $response->json() as $row) {
            if (! is_array($row) || count($row) < 3 || ! is_string($row[2]) || ! str_starts_with($row[2], 'c')) {
                continue;
            }

            $i = (int) substr($row[2], 1);
            if (! array_key_exists($i, $results)) {
                continue;
            }

            $results[$i] = $row[0] === 'doveadmResponse'
                ? ['ok' => true, 'data' => $row[1]]
                : ['ok' => false, 'error' => is_array($row[1]) ? ($row[1]['exitCode'] ?? $row[1]['type'] ?? 'error') : 'error'];
        }

        return $results;
    }

    /**
     * Storage used and inbox counts per mailbox.
     *
     * @param  list<string>  $emails
     * @return array<string, array{bytes: int|null, messages: int|null, unread: int|null, error: int|string|null}>
     *
     * @throws MailServerException
     */
    public function mailboxUsage(array $emails): array
    {
        $commands = [];
        foreach ($emails as $email) {
            $commands[] = ['quotaGet', ['user' => $email]];
            $commands[] = ['mailboxStatus', ['user' => $email, 'field' => ['messages', 'unseen'], 'mailboxMask' => ['INBOX']]];
        }

        $results = $this->run($commands);
        $usage = [];

        foreach (array_values($emails) as $i => $email) {
            $quota = $results[$i * 2];
            $status = $results[$i * 2 + 1];
            $bytes = null;
            $messages = null;
            $unread = null;

            if ($quota['ok']) {
                foreach ((array) $quota['data'] as $row) {
                    if (($row['type'] ?? '') === 'STORAGE' && is_numeric($row['value'] ?? null)) {
                        $bytes = (int) $row['value'] * 1024; // doveadm reports KiB
                    }
                }
            }

            if ($status['ok']) {
                $inbox = ((array) $status['data'])[0] ?? [];
                $messages = is_numeric($inbox['messages'] ?? null) ? (int) $inbox['messages'] : null;
                $unread = is_numeric($inbox['unseen'] ?? null) ? (int) $inbox['unseen'] : null;
            }

            $usage[$email] = [
                'bytes' => $bytes,
                'messages' => $messages,
                'unread' => $unread,
                'error' => $quota['ok'] ? ($status['ok'] ? null : $status['error']) : $quota['error'],
            ];
        }

        return $usage;
    }

    /**
     * Deletes every message in every folder of these mailboxes.
     *
     * @param  list<string>  $emails
     *
     * @throws MailServerException when any mailbox could not be emptied
     */
    public function expungeAll(array $emails): void
    {
        $commands = array_map(
            fn (string $email) => ['expunge', ['user' => $email, 'query' => ['mailbox', '*', 'all']]],
            $emails,
        );

        foreach ($this->run($commands) as $i => $result) {
            // A mailbox that was never used has nothing to remove.
            if (! $result['ok'] && $result['error'] !== self::NO_SUCH_USER) {
                throw new MailServerException("Could not remove the mail of {$emails[$i]} from the mail server (doveadm error {$result['error']}).");
            }
        }
    }

    /**
     * Cheap call to see that the API answers and accepts the key.
     *
     * @throws MailServerException
     */
    public function ping(): void
    {
        $result = $this->run([['who', []]])[0];

        if (! $result['ok']) {
            throw new MailServerException("Dovecot API answered with error {$result['error']}.");
        }
    }
}
