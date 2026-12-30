<?php

namespace App\Services\Mail;

use App\Models\Domain;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The server's line of outgoing emails, for Admin > Email Queue.
 *
 * The web user may not ask or change Postfix, so deploy/mail-queue-agent.py
 * (root, all the time) does both: it writes status.json, read here, sets the
 * speed found in wanted.json and does what ask.json asks for, both written here.
 */
class MailQueue
{
    /** Older than this, the figures are no longer true (the agent reports every few seconds). */
    private const STALE_SECONDS = 300;

    /** The two things the agent does on request. */
    public const CHECK = 'check';

    public const RESTART = 'restart';

    /** The agent does not do a request any more that is older than this. */
    private const ASK_SECONDS = 120;

    /** @var array<string, mixed>|false|null */
    private array|false|null $status = null;

    /** @return array<string, mixed>|null the agent's last report, or null when it never ran */
    public function status(): ?array
    {
        if ($this->status === null) {
            $data = json_decode((string) @file_get_contents($this->path('status.json')), true);
            $this->status = is_array($data) && isset($data['at'], $data['line'], $data['speed'], $data['sent'], $data['queue']) ? $data : false;
        }

        return $this->status ?: null;
    }

    /** The agent stopped: its last report is some minutes old. */
    public function isStale(): bool
    {
        $status = $this->status();

        return $status !== null && $status['at'] < now()->timestamp - self::STALE_SECONDS;
    }

    /** Emails waiting now, or null when that is not known. */
    public function waiting(): ?int
    {
        return $this->status() === null || $this->isStale() ? null : (int) $this->status['queue']['total'];
    }

    public function portIsClosed(): bool
    {
        return ! $this->isStale() && ($this->status()['line']['port'] ?? null) === 'closed';
    }

    public function maxPerMinute(): int
    {
        return max(1, (int) config('mailserver.queue.max_per_minute'));
    }

    /** Emails a minute the admin asked for; before the first choice, the speed the server has. */
    public function wantedSpeed(): ?int
    {
        $wanted = json_decode((string) @file_get_contents($this->path('wanted.json')), true)['per_minute'] ?? null;

        return is_int($wanted) ? $wanted : ($this->status()['speed']['per_minute'] ?? null);
    }

    /** The server does not send at the chosen speed yet (it is set within a minute). */
    public function speedIsPending(): bool
    {
        return $this->status() !== null && $this->wantedSpeed() !== ($this->status['speed']['per_minute'] ?? null);
    }

    /** @throws MailServerException */
    public function setSpeed(int $perMinute): void
    {
        $this->write('wanted.json', ['per_minute' => max(1, min($this->maxPerMinute(), $perMinute))]);
    }

    /** The agent is at work and new enough to know the buttons. */
    public function takesRequests(): bool
    {
        return $this->status() !== null && ! $this->isStale() && isset($this->status['service'], $this->status['free']);
    }

    /** Null when that is not known. */
    public function isRunning(): ?bool
    {
        return $this->takesRequests() ? (bool) $this->status['service']['running'] : null;
    }

    /** From this moment on (a timestamp) the agent does this again; it limits how often. */
    public function freeAt(string $action): int
    {
        return (int) ($this->status()['free'][$action] ?? 0);
    }

    /**
     * Tests port 25 or restarts Postfix; the agent does it within some seconds.
     *
     * @throws MailServerException
     */
    public function ask(string $action): void
    {
        $this->write('ask.json', ['id' => bin2hex(random_bytes(8)), 'action' => $action, 'at' => now()->timestamp]);
    }

    /** What was asked for and is not done yet: CHECK, RESTART or null. */
    public function pending(): ?string
    {
        $ask = $this->lastAsk();

        return $ask !== null && ! $this->isAnswered($ask) && $ask['at'] >= now()->timestamp - self::ASK_SECONDS ? $ask['action'] : null;
    }

    /**
     * How the last request ended, for an hour.
     *
     * @return array{ok: bool, at: int, text: string}|null
     */
    public function answer(): ?array
    {
        $ask = $this->lastAsk();
        if ($ask === null || $this->pending() !== null || $ask['at'] < now()->timestamp - 3600) {
            return null;
        }
        if (! $this->isAnswered($ask)) {
            return ['ok' => false, 'at' => $ask['at'], 'text' => 'The server did not answer the last request. Try again.'];
        }

        $answer = $this->status['answer'];
        [$ok, $text] = match ($answer['result']) {
            'open' => [true, 'Port 25 is open.'],
            'closed' => [false, 'Port 25 gave no answer. It is tested again by itself.'],
            'done' => [true, 'The mail server was restarted and is running.'],
            'too_soon' => [false, 'Not restarted: the last restart was only some minutes ago.'],
            'bad_settings' => [false, 'Not restarted: Postfix found a mistake in its settings and would not have come back. See "postfix check" on the server.'],
            default => [false, $answer['action'] === self::RESTART
                ? 'The mail server did not come back after the restart. See "systemctl status postfix" on the server.'
                : 'The check did not work. See "journalctl -t hunario-mail-queue" on the server.'],
        };

        return ['ok' => $ok, 'at' => (int) $answer['at'], 'text' => $text];
    }

    /**
     * The next tries, soonest first: about when each is through, and whether the
     * email was tried before. Empty while nothing goes out.
     *
     * @return list<array{at: int, again: bool}>
     */
    public function nextTries(): array
    {
        $status = $this->status();
        if ($status === null || $this->isStale() || $status['queue']['total'] === 0 || $status['line']['paused'] || $status['line']['port'] === 'closed') {
            return [];
        }

        // An agent from before it reported them: one pace after the last try.
        return $status['next'] ?? [['at' => ($status['latest'][0]['at'] ?? $status['at']) + $this->pace(), 'again' => false]];
    }

    /** Seconds from one email to the next, as measured on the last ones. */
    public function pace(): int
    {
        $status = $this->status();

        return max(1, (int) ($status['pace'] ?? ($status['speed']['delay'] ?? 0) + 5));
    }

    /** Waiting emails that were tried already; Postfix tries them again on its own times. */
    public function triedBefore(): int
    {
        return min((int) ($this->status()['queue']['again'] ?? 0), (int) ($this->status()['queue']['total'] ?? 0));
    }

    /**
     * How long the line needs for the emails not tried yet, at the pace of the
     * last ones, if no new ones come. Null when there are none, and while port 25
     * is closed: then nobody can say.
     */
    public function minutesLeft(): ?int
    {
        $status = $this->status();
        $new = ($status['queue']['total'] ?? 0) - $this->triedBefore();
        if ($new === 0 || $this->isStale() || $status['line']['port'] !== 'open' || $status['line']['paused']) {
            return null;
        }

        return (int) ceil($new * $this->pace() / 60);
    }

    /**
     * Waiting emails per domain of this panel, most first. Other websites on the
     * server use the same line; they are only counted.
     *
     * @return array{domains: array<string, int>, others: int}
     */
    public function byDomain(): array
    {
        $counts = collect($this->status()['queue']['by_domain'] ?? []);
        $own = $counts->only($this->ownDomains())->sortDesc();

        return ['domains' => $own->all(), 'others' => (int) ($counts->sum() - $own->sum())];
    }

    /**
     * Waiting emails sent from this panel's domains, oldest first.
     *
     * @return Collection<int, array{id: string, at: Carbon, from: string, to: list<string>, recipients: int, next: Carbon|null, tried: bool, reason: string}>
     */
    public function messages(?string $domain = null): Collection
    {
        $own = array_flip($this->ownDomains());

        return collect($this->status()['queue']['messages'] ?? [])
            ->filter(function (array $m) use ($own, $domain) {
                $from = Str::afterLast($m['from'], '@');

                return isset($own[$from]) && ($domain === null || $domain === $from);
            })
            ->map(fn (array $m) => [
                'id' => $m['id'],
                'at' => Carbon::createFromTimestamp($m['at']),
                'from' => $m['from'],
                'to' => $m['to'],
                'recipients' => $m['recipients'],
                // About when its next try is through.
                'next' => isset($m['next']) && ! $this->isStale() ? Carbon::createFromTimestamp($m['next']) : null,
            ] + $this->explain((string) $m['reason']))
            ->values();
    }

    /** @return array{tried: bool, reason: string} why an email is still waiting, in plain words */
    private function explain(string $reason): array
    {
        return match (true) {
            $reason === '' => ['tried' => false, 'reason' => 'Waiting for its turn.'],
            str_contains($reason, 'deferred transport') => ['tried' => false, 'reason' => 'Waiting: the line is paused until port 25 opens.'],
            (bool) preg_match('/:25: .*(timed out|unreachable|No route)/', $reason) => ['tried' => true, 'reason' => 'Tried: port 25 gave no answer.'],
            str_contains($reason, 'Connection refused') => ['tried' => true, 'reason' => 'Tried: the receiving server refused the connection.'],
            (bool) preg_match('/Host or domain name not found|Name service error/', $reason) => ['tried' => true, 'reason' => 'Tried: the domain of this address was not found.'],
            default => ['tried' => true, 'reason' => 'Tried, not taken yet: '.Str::limit($reason, 160)],
        };
    }

    /** @return array{id: string, action: string, at: int}|null */
    private function lastAsk(): ?array
    {
        $ask = json_decode((string) @file_get_contents($this->path('ask.json')), true);

        return is_array($ask) && isset($ask['id'], $ask['action'], $ask['at']) ? $ask : null;
    }

    /** @param array{id: string, action: string, at: int} $ask */
    private function isAnswered(array $ask): bool
    {
        return ($this->status()['answer']['id'] ?? null) === $ask['id'];
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws MailServerException
     */
    private function write(string $name, array $data): void
    {
        $dir = $this->path();
        $file = $this->path($name);

        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new MailServerException("Could not make the folder {$dir}.");
        }
        if (@file_put_contents($file.'.tmp', json_encode($data)) === false || ! @rename($file.'.tmp', $file)) {
            throw new MailServerException("Could not write {$file}.");
        }
    }

    /** @return list<string> */
    private function ownDomains(): array
    {
        return once(fn () => Domain::query()->pluck('name')->map(fn ($name) => strtolower((string) $name))->all());
    }

    private function path(string $file = ''): string
    {
        return rtrim((string) config('mailserver.queue.path'), '/\\').($file === '' ? '' : '/'.$file);
    }
}
