<?php

namespace App\Services\Dns;

use App\Models\Domain;

/**
 * Looks up the live DNS of a domain and compares it with the records our mail
 * server needs (MX, SPF, DKIM, DMARC) plus the SSL certificate of the mail host.
 * The result is saved on the domain.
 */
class DomainDnsChecker
{
    public function __construct(
        private readonly DnsResolver $dns,
        private readonly TlsProbe $tls,
    ) {}

    public function check(Domain $domain): Domain
    {
        $report = [
            'mx' => $this->checkMx($domain),
            'spf' => $this->checkSpf($domain),
            'dkim' => $this->checkDkim($domain),
            'dmarc' => $this->checkDmarc($domain),
            'ssl' => $this->checkSsl($domain),
            'ptr' => $this->checkPtr($domain),
        ];

        foreach (array_keys(Domain::CHECKS) as $key) {
            $domain->{$key.'_ok'} = $report[$key]['ok'];
        }

        $domain->dns_report = $report;
        $domain->last_checked_at = now();

        if ($domain->mx_ok && ! $domain->verified_at) {
            $domain->verified_at = now();
        }

        $domain->save();

        return $domain;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function checkMx(Domain $domain): array
    {
        $targets = $this->dns->mx($domain->name);

        if ($targets === []) {
            return $this->result(false, 'No MX record found.');
        }

        if (! in_array(strtolower($domain->mail_host), $targets, true)) {
            return $this->result(false, 'MX points to '.implode(', ', $targets).", not to {$domain->mail_host}.");
        }

        $ips = $this->dns->a($domain->mail_host);
        if ($ips === []) {
            return $this->result(false, "MX is correct, but {$domain->mail_host} has no A record (IP address).");
        }

        $serverIp = config('mailserver.ip');
        if ($serverIp && ! in_array($serverIp, $ips, true)) {
            return $this->result(false, "{$domain->mail_host} points to ".implode(', ', $ips).", not to this server ({$serverIp}).");
        }

        return $this->result(true, "MX points to {$domain->mail_host} (".implode(', ', $ips).').');
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function checkSpf(Domain $domain): array
    {
        $spf = array_values(array_filter(
            $this->dns->txt($domain->name),
            fn (string $txt) => str_starts_with(strtolower(trim($txt)), 'v=spf1'),
        ));

        if ($spf === []) {
            return $this->result(false, 'No SPF record found.');
        }

        if (count($spf) > 1) {
            return $this->result(false, 'More than one SPF record found. Keep only one "v=spf1" record.');
        }

        $record = trim($spf[0]);
        $mechanisms = array_map(fn ($part) => ltrim(strtolower($part), '+'), preg_split('/\s+/', $record));
        $host = strtolower($domain->mail_host);
        $ip = config('mailserver.ip');

        $allowsUs = in_array('mx', $mechanisms, true)
            || in_array("mx:{$domain->name}", $mechanisms, true)
            || in_array("a:{$host}", $mechanisms, true)
            || ($ip && in_array("ip4:{$ip}", $mechanisms, true));

        return $allowsUs
            ? $this->result(true, "SPF found: {$record}")
            : $this->result(false, "SPF found but it does not allow our server: {$record}");
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function checkDkim(Domain $domain): array
    {
        $records = $this->dns->txt($domain->dkimRecordName());
        $dkim = collect($records)->first(fn (string $txt) => str_contains(strtolower($txt), 'p='));

        if ($dkim === null) {
            return $this->result(false, "No DKIM record found at {$domain->dkimRecordName()}.");
        }

        preg_match('/(?:^|;)\s*p=([^;]*)/i', $dkim, $match);
        $published = preg_replace('/\s+/', '', $match[1] ?? '');

        return $published !== '' && $published === $domain->dkim_public_key
            ? $this->result(true, "DKIM key at {$domain->dkimRecordName()} matches.")
            : $this->result(false, "A DKIM record exists at {$domain->dkimRecordName()} but the key does not match ours.");
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function checkDmarc(Domain $domain): array
    {
        $dmarc = collect($this->dns->txt("_dmarc.{$domain->name}"))
            ->first(fn (string $txt) => str_starts_with(strtolower(trim($txt)), 'v=dmarc1'));

        return $dmarc
            ? $this->result(true, 'DMARC found: '.trim($dmarc))
            : $this->result(false, "No DMARC record found at _dmarc.{$domain->name}.");
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function checkSsl(Domain $domain): array
    {
        return $this->tls->check($domain->mail_host, (int) config('mailserver.ssl_check_port', 993));
    }

    /**
     * PTR is a server setting, shown for information only (not a domain check).
     *
     * @return array{ok: bool|null, message: string}
     */
    private function checkPtr(Domain $domain): array
    {
        $ip = config('mailserver.ip');
        if (! $ip) {
            return ['ok' => null, 'message' => 'Set MAIL_SERVER_IP in .env to check reverse DNS.'];
        }

        $ptr = $this->dns->ptr($ip);

        return $ptr === strtolower($domain->mail_host)
            ? $this->result(true, "{$ip} resolves back to {$ptr}.")
            : $this->result(false, $ptr ? "{$ip} resolves back to {$ptr}, not {$domain->mail_host}." : "No reverse DNS for {$ip}.");
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function result(bool $ok, string $message): array
    {
        return ['ok' => $ok, 'message' => $message];
    }
}
