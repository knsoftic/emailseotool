<?php

namespace App\Models;

use Database\Factories\DomainFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A mail domain such as hunario.com. Mailboxes are created on active domains.
 */
class Domain extends Model
{
    /** @use HasFactory<DomainFactory> */
    use HasFactory;

    /** The DNS checks, in display order. */
    public const CHECKS = [
        'mx' => 'MX',
        'spf' => 'SPF',
        'dkim' => 'DKIM',
        'dmarc' => 'DMARC',
        'ssl' => 'SSL',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'mail_host',
        'is_active',
        'dkim_selector',
        'dkim_public_key',
        'dkim_private_key',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'dkim_private_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'mx_ok' => 'boolean',
            'spf_ok' => 'boolean',
            'dkim_ok' => 'boolean',
            'dmarc_ok' => 'boolean',
            'ssl_ok' => 'boolean',
            'dns_report' => 'array',
            'dkim_private_key' => 'encrypted',
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<EmailAccount, $this>
     */
    public function emailAccounts(): HasMany
    {
        return $this->hasMany(EmailAccount::class);
    }

    /** Verified = its MX record points to our mail server. */
    public function isVerified(): bool
    {
        return $this->mx_ok === true;
    }

    /** Number of DNS checks that pass (out of count(CHECKS)). */
    public function passedChecks(): int
    {
        return collect(array_keys(self::CHECKS))->filter(fn ($key) => $this->{$key.'_ok'} === true)->count();
    }

    public function dkimRecordName(): string
    {
        return "{$this->dkim_selector}._domainkey.{$this->name}";
    }

    public function dkimRecordValue(): string
    {
        return "v=DKIM1; k=rsa; p={$this->dkim_public_key}";
    }

    public function spfRecordValue(): string
    {
        $ip = config('mailserver.ip');

        return 'v=spf1 mx'.($ip ? " ip4:{$ip}" : '').' ~all';
    }

    public function dmarcRecordValue(): string
    {
        return "v=DMARC1; p=none; rua=mailto:postmaster@{$this->name}; adkim=r; aspf=r";
    }

    /**
     * The DNS records the admin must add for this domain.
     *
     * @return list<array{check: string|null, type: string, host: string, value: string, priority?: int, note: string}>
     */
    public function requiredDnsRecords(): array
    {
        $ip = config('mailserver.ip');

        return [
            [
                'check' => 'mx', 'type' => 'MX', 'host' => $this->name, 'value' => $this->mail_host, 'priority' => 10,
                'note' => 'Sends this domain\'s incoming mail to our server.',
            ],
            [
                'check' => 'mx', 'type' => 'A', 'host' => $this->mail_host, 'value' => $ip ?: 'YOUR_SERVER_IP',
                'note' => 'The mail host must point to the server IP. Add it once, in the DNS of the mail host\'s domain.',
            ],
            [
                'check' => 'spf', 'type' => 'TXT', 'host' => $this->name, 'value' => $this->spfRecordValue(),
                'note' => 'Allows our server to send mail for this domain. Keep only one "v=spf1" record.',
            ],
            [
                'check' => 'dkim', 'type' => 'TXT', 'host' => $this->dkimRecordName(), 'value' => $this->dkimRecordValue(),
                'note' => 'Public key used to sign outgoing mail.',
            ],
            [
                'check' => 'dmarc', 'type' => 'TXT', 'host' => "_dmarc.{$this->name}", 'value' => $this->dmarcRecordValue(),
                'note' => 'Start with p=none. Change to p=quarantine when SPF and DKIM pass.',
            ],
            [
                'check' => null, 'type' => 'PTR', 'host' => $ip ?: 'YOUR_SERVER_IP', 'value' => $this->mail_host,
                'note' => 'Reverse DNS. Set it once at your VPS provider (not in the domain DNS).',
            ],
        ];
    }
}
