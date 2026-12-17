<?php

namespace App\Services\Dns;

/**
 * Thin wrapper around PHP's DNS functions, so the checker can be tested
 * without real DNS lookups.
 */
class DnsResolver
{
    /**
     * MX targets of a domain, lowercased, without the trailing dot.
     *
     * @return list<string>
     */
    public function mx(string $domain): array
    {
        return array_values(array_map(
            fn (array $record) => rtrim(strtolower($record['target'] ?? ''), '.'),
            $this->lookup($domain, DNS_MX),
        ));
    }

    /**
     * TXT records of a host (each record's strings joined).
     *
     * @return list<string>
     */
    public function txt(string $host): array
    {
        return array_values(array_map(
            fn (array $record) => isset($record['entries']) ? implode('', $record['entries']) : ($record['txt'] ?? ''),
            $this->lookup($host, DNS_TXT),
        ));
    }

    /**
     * IPv4 addresses of a host.
     *
     * @return list<string>
     */
    public function a(string $host): array
    {
        return array_values(array_map(fn (array $record) => $record['ip'] ?? '', $this->lookup($host, DNS_A)));
    }

    /** Reverse DNS (PTR) name of an IP address, or null. */
    public function ptr(string $ip): ?string
    {
        $name = @gethostbyaddr($ip);

        return ($name === false || $name === $ip) ? null : rtrim(strtolower($name), '.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function lookup(string $host, int $type): array
    {
        $records = @dns_get_record($host, $type);

        return is_array($records) ? $records : [];
    }
}
