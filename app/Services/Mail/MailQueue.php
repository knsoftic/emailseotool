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
 * (root, every minute) does both: it writes status.json, read here, and sets
 * the speed found in wanted.json, written here.
 */
class MailQueue
{
    /** Older than this, the figures are no longer true (the agent runs every minute). */
    private const STALE_SECONDS = 300;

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
        $perMinute = max(1, min($this->maxPerMinute(), $perMinute));
        $dir = $this->path();
        $file = $this->path('wanted.json');

        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new MailServerException("Could not make the folder {$dir}.");
        }
        if (@file_put_contents($file.'.tmp', json_encode(['per_minute' => $perMinute])) === false || ! @rename($file.'.tmp', $file)) {
            throw new MailServerException("Could not write {$file}.");
        }
    }

    /**
     * How long the line needs at the speed of the last hour (or at the set
     * speed when nothing went out), if no new emails come. Null while port 25
     * is closed: then nobody can say.
     */
    public function minutesLeft(): ?int
    {
        $status = $this->status();
        if ($status === null || $this->isStale() || $status['queue']['total'] === 0 || $status['line']['port'] !== 'open' || $status['line']['paused']) {
            return null;
        }

        $perMinute = $status['sent']['ten_minutes'] >= 5 ? $status['sent']['ten_minutes'] / 10 : ($status['speed']['per_minute'] ?? 0);

        return $perMinute > 0 ? (int) ceil($status['queue']['total'] / $perMinute) : null;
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
     * @return Collection<int, array{id: string, at: Carbon, from: string, to: list<string>, recipients: int, tried: bool, reason: string}>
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
            ] + $this->explain((string) $m['reason']))
            ->values();
    }

    /** @return array{tried: bool, reason: string} why an email is still waiting, in plain words */
    private function explain(string $reason): array
    {
        return match (true) {
            $reason === '' => ['tried' => false, 'reason' => 'Waiting for its turn.'],
            str_contains($reason, 'deferred transport') => ['tried' => false, 'reason' => 'Waiting: the line is paused until port 25 opens.'],
            (bool) preg_match('/:25: .*(timed out|unreachable|No route)/', $reason) => ['tried' => true, 'reason' => 'Tried: port 25 gave no answer. It is tried again.'],
            str_contains($reason, 'Connection refused') => ['tried' => true, 'reason' => 'Tried: the receiving server refused the connection. It is tried again.'],
            (bool) preg_match('/Host or domain name not found|Name service error/', $reason) => ['tried' => true, 'reason' => 'Tried: the domain of this address was not found. It is tried again.'],
            default => ['tried' => true, 'reason' => 'Tried, and tried again later: '.Str::limit($reason, 160)],
        };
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
