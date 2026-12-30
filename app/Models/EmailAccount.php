<?php

namespace App\Models;

use App\Support\MailboxPassword;
use Database\Factories\EmailAccountFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A mailbox such as usman@hunario.com, owned by one user.
 */
class EmailAccount extends Model
{
    /** @use HasFactory<EmailAccountFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'domain_id',
        'local_part',
        'email',
        'quota_mb',
        'is_active',
        'imap_enabled',
        'smtp_enabled',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quota_mb' => 'integer',
            'used_bytes' => 'integer',
            'inbox_messages' => 'integer',
            'inbox_unread' => 'integer',
            'is_active' => 'boolean',
            'imap_enabled' => 'boolean',
            'smtp_enabled' => 'boolean',
            'last_synced_at' => 'datetime',
            'notified_uidnext' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Domain, $this>
     */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }

    /**
     * @return HasMany<EmailLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    /**
     * What the mail server log says about an email this mailbox sent, by recipient.
     *
     * @return Collection<int, EmailLog>
     */
    public function deliveriesOf(string $messageId): Collection
    {
        return $messageId === '' ? new Collection : $this->logs()
            ->where('direction', EmailLog::DIRECTION_OUT)
            ->where('message_id', $messageId)
            ->orderBy('to_email')
            ->get();
    }

    /** Store a new password as a Dovecot SHA512-CRYPT hash (never in plain text). */
    public function setPassword(string $plain): static
    {
        $this->password_hash = MailboxPassword::hash($plain);

        return $this;
    }

    public function checkPassword(string $plain): bool
    {
        return MailboxPassword::verify($plain, (string) $this->password_hash);
    }

    /** Whether email can be sent from this mailbox now (enabled, SMTP on, domain enabled). */
    public function canSend(): bool
    {
        return $this->is_active && $this->smtp_enabled && ($this->domain === null || $this->domain->is_active);
    }

    public function usedPercent(): int
    {
        if ($this->quota_mb <= 0) {
            return 0;
        }

        return (int) min(100, round($this->used_bytes / ($this->quota_mb * 1048576) * 100));
    }
}
