<?php

namespace App\Services\Mail;

use App\Services\Dns\TlsProbe;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Live health checks for the admin's Mail Server page. Every check is real:
 * a port is open or not, the API answers or not, a job ran recently or not.
 */
class MailServerStatus
{
    public function __construct(
        private readonly DoveadmClient $doveadm,
        private readonly TlsProbe $tls,
    ) {}

    /**
     * @return list<array{label: string, ok: bool|null, detail: string}>
     */
    public function checks(): array
    {
        $ports = config('mailserver.ports');
        $host = (string) config('mailserver.hostname');

        $imap = $this->port('IMAP, SSL (port '.$ports['imaps'].')', $ports['imaps'], false);

        $checks = [
            $this->port('Incoming mail (SMTP, port '.$ports['smtp'].')', $ports['smtp'], true),
            $this->port('Sending from mail apps (port '.$ports['submission'].')', $ports['submission'], true),
            $this->port('Sending from mail apps, SSL (port '.$ports['submissions'].')', $ports['submissions'], false),
            $imap,
            $this->doveadmCheck(),
        ];

        if ($host !== '') {
            // Only worth the network round trip once IMAP runs here.
            $tls = $imap['ok']
                ? $this->tls->check($host, (int) $ports['imaps'], 5)
                : ['ok' => null, 'message' => "Checked once IMAP answers on port {$ports['imaps']}."];
            $checks[] = ['label' => "SSL certificate of {$host}", 'ok' => $tls['ok'], 'detail' => $tls['message']];
        }

        $checks[] = $this->job('Mail log import (every minute)', MailLogImporter::LAST_RUN_KEY, 5, 'mail:import-log', 'log_file',
            fn (array $run) => "Last run {$this->ago($run)}: {$run['lines']} log lines read, {$run['logs']} email records written.");
        $checks[] = $this->job('DKIM keys for Rspamd (every minute)', DkimKeyStore::LAST_RUN_KEY, 5, 'mail:sync-dkim', 'dkim_key_path',
            fn (array $run) => "Last run {$this->ago($run)}: {$run['written']} written, {$run['unchanged']} unchanged, {$run['removed']} removed.");
        $checks[] = $this->job('Mailbox sizes and inbox counts (every 5 minutes)', MailboxUsageSync::LAST_RUN_KEY, 15, 'mail:sync-usage', 'doveadm.url',
            fn (array $run) => "Last run {$this->ago($run)}: {$run['synced']} mailboxes updated".($run['failed'] ? ", {$run['failed']} failed." : '.'));

        return $checks;
    }

    /**
     * @return array{label: string, ok: bool, detail: string}
     */
    protected function port(string $label, int $port, bool $readBanner): array
    {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 2);

        if ($socket === false) {
            // Short reason instead of the operating system's long error text.
            $reason = match ($errno) {
                111, 10061 => 'connection refused, the service is not running',
                0, 110, 10060 => 'no answer within 2 seconds',
                default => mb_strimwidth((string) $error, 0, 80, '…'),
            };

            return ['label' => $label, 'ok' => false, 'detail' => "Nothing answers on this port ({$reason})."];
        }

        $detail = 'Answering.';
        if ($readBanner) {
            stream_set_timeout($socket, 3);
            $banner = trim((string) fgets($socket, 512));
            $detail = $banner !== '' ? "Answering: {$banner}" : 'Answering (no greeting received).';
            @fwrite($socket, "QUIT\r\n");
        }
        fclose($socket);

        return ['label' => $label, 'ok' => true, 'detail' => $detail];
    }

    /**
     * @return array{label: string, ok: bool|null, detail: string}
     */
    private function doveadmCheck(): array
    {
        $label = 'Dovecot API (mailbox sizes, removing deleted mail)';

        if (! $this->doveadm->configured()) {
            return ['label' => $label, 'ok' => null, 'detail' => 'Not set up yet: DOVEADM_API_URL and DOVEADM_API_KEY in .env.'];
        }

        try {
            $this->doveadm->ping();
        } catch (MailServerException $e) {
            return ['label' => $label, 'ok' => false, 'detail' => $e->getMessage()];
        }

        return ['label' => $label, 'ok' => true, 'detail' => 'Answering and accepting the API key.'];
    }

    /**
     * A scheduled job: OK when its last run had no error and is recent.
     *
     * @param  callable(array<string, mixed>): string  $describe
     * @return array{label: string, ok: bool|null, detail: string}
     */
    private function job(string $label, string $cacheKey, int $maxMinutes, string $command, string $setting, callable $describe): array
    {
        if (blank(config('mailserver.'.$setting))) {
            return ['label' => $label, 'ok' => null, 'detail' => 'Not set up yet (no '.$setting.' setting).'];
        }

        $run = Cache::get($cacheKey);

        if (! is_array($run) || empty($run['at'])) {
            return ['label' => $label, 'ok' => false, 'detail' => "Never ran. Check the scheduler cron of the www user (php artisan schedule:run), or run: php artisan {$command}"];
        }

        if (! empty($run['error'])) {
            return ['label' => $label, 'ok' => false, 'detail' => "Failed {$this->ago($run)}: {$run['error']}"];
        }

        if (CarbonImmutable::parse($run['at'])->lt(now()->subMinutes($maxMinutes))) {
            return ['label' => $label, 'ok' => false, 'detail' => "Last run {$this->ago($run)}: the scheduler seems to have stopped."];
        }

        return ['label' => $label, 'ok' => true, 'detail' => $describe($run)];
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function ago(array $run): string
    {
        return CarbonImmutable::parse($run['at'])->diffForHumans();
    }
}
