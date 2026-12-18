<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Platform customer (e.g. "Usman"). Created by an admin, logs in to the user panel
 * with the "web" guard.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'phone',
        'password',
        'is_active',
        'storage_limit_mb',
        'daily_send_limit',
        'expires_at',
        'last_login_at',
        'last_login_ip',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'storage_limit_mb' => 'integer',
            'daily_send_limit' => 'integer',
            'expires_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<EmailAccount, $this>
     */
    public function emailAccounts(): HasMany
    {
        return $this->hasMany(EmailAccount::class);
    }

    /**
     * Email marketing: websites the user reaches out to.
     *
     * @return HasMany<Contact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * An uploaded contacts file waiting for review (at most one).
     *
     * @return HasMany<ContactImport, $this>
     */
    public function contactImports(): HasMany
    {
        return $this->hasMany(ContactImport::class);
    }

    /**
     * @return HasMany<Campaign, $this>
     */
    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    /**
     * Email marketing: the user's reusable emails.
     *
     * @return HasMany<EmailTemplate, $this>
     */
    public function emailTemplates(): HasMany
    {
        return $this->hasMany(EmailTemplate::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * Preferences; an unsaved default row when the user never changed them.
     *
     * @return HasOne<UserSetting, $this>
     */
    public function settings(): HasOne
    {
        return $this->hasOne(UserSetting::class)->withDefault(['theme' => 'system']);
    }

    /** A date shown in the user's own timezone. */
    public function localTime(?CarbonInterface $date): ?CarbonInterface
    {
        return $date?->copy()->setTimezone($this->settings->timezoneName());
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Active and not expired. */
    public function canLogIn(): bool
    {
        return $this->is_active && ! $this->isExpired();
    }

    /** "active", "suspended" or "expired" (for badges and filters). */
    public function status(): string
    {
        return match (true) {
            ! $this->is_active => 'suspended',
            $this->isExpired() => 'expired',
            default => 'active',
        };
    }

    /** Quota (MB) already given to this user's mailboxes. */
    public function allocatedQuotaMb(?int $exceptAccountId = null): int
    {
        return (int) $this->emailAccounts()
            ->when($exceptAccountId, fn ($query) => $query->whereKeyNot($exceptAccountId))
            ->sum('quota_mb');
    }
}
