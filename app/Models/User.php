<?php

namespace App\Models;

use App\Models\Concerns\HasTwoFactor;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use App\Support\SystemMail;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

/**
 * Platform customer (e.g. "Usman"). Created by an admin, logs in to the user panel
 * with the "web" guard.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasTwoFactor, Notifiable;

    /** Ordinary user: no role. Any other value of "role" is the key of an App\Models\Role. */
    public const ROLE_USER = 'user';

    /** The "Teacher" role. */
    public const ROLE_REQUESTER = Role::TEACHER;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => self::ROLE_USER,
        'requester_all_domains' => true,
    ];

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
        'plan_id',
        'storage_limit_mb',
        'daily_send_limit',
        'mailbox_limit',
        'contact_limit',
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
            'is_beta_tester' => 'boolean',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'requester_id' => 'integer',
            'requester_all_domains' => 'boolean',
            'plan_id' => 'integer',
            'storage_limit_mb' => 'integer',
            'daily_send_limit' => 'integer',
            'mailbox_limit' => 'integer',
            'contact_limit' => 'integer',
            'expires_at' => 'datetime',
            'last_login_at' => 'datetime',
            'new_mail_notified_at' => 'datetime',
        ];
    }

    /**
     * Subscription plan (Phase 7); null = limits set by hand.
     *
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** The admin changed the storage or sending limit by hand after giving the plan. */
    public function limitsDifferFromPlan(): bool
    {
        return $this->plan !== null && (
            $this->storage_limit_mb !== $this->plan->storage_limit_mb
            || $this->daily_send_limit !== $this->plan->daily_send_limit
            || $this->mailbox_limit !== $this->plan->mailbox_limit
            || $this->contact_limit !== $this->plan->contact_limit
        );
    }

    /** How many more mailboxes the user may get; null = no limit. */
    public function mailboxRoom(): ?int
    {
        return $this->mailbox_limit === null ? null : max(0, $this->mailbox_limit - $this->emailAccounts()->count());
    }

    /** How many more contacts the user may add; null = no limit. */
    public function contactRoom(): ?int
    {
        return $this->contact_limit === null ? null : max(0, $this->contact_limit - $this->contacts()->count());
    }

    /** Days until the account expires (0 = today), or null when it never does or already has. */
    public function daysLeft(): ?int
    {
        if ($this->expires_at === null || $this->isExpired()) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->expires_at->copy()->startOfDay());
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
     * @return HasMany<SavedAudience, $this>
     */
    public function savedAudiences(): HasMany
    {
        return $this->hasMany(SavedAudience::class);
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
     * New users and mailboxes this user asked for (App\Models\Role: users.request, mailboxes.request).
     *
     * @return HasMany<AccountRequest, $this>
     */
    public function accountRequests(): HasMany
    {
        return $this->hasMany(AccountRequest::class, 'requested_by');
    }

    /**
     * The teacher (or user with another role) this user belongs to; the admin can move them.
     *
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /**
     * The only domains this requester may ask for mailboxes on, when
     * requester_all_domains is off (the admin ticks them).
     *
     * @return BelongsToMany<Domain, $this>
     */
    public function requesterDomains(): BelongsToMany
    {
        return $this->belongsToMany(Domain::class, 'domain_requester')->orderBy('name');
    }

    /**
     * Active domains this requester may ask for mailboxes on (new users and
     * more mailboxes for their users).
     *
     * @return Builder<Domain>
     */
    public function requestableDomains(): Builder
    {
        return Domain::query()
            ->where('is_active', true)
            ->when(! $this->requester_all_domains, fn ($query) => $query->whereIn('domains.id',
                DB::table('domain_requester')->where('user_id', $this->id)->select('domain_id')))
            ->orderBy('name');
    }

    /**
     * Users who belong to this one. What this one sees and does for them
     * under My Users is set by the role.
     *
     * @return HasMany<User, $this>
     */
    public function requestedUsers(): HasMany
    {
        return $this->hasMany(User::class, 'requester_id');
    }

    /**
     * The role with its permissions (Admin > Roles); null for an ordinary user.
     *
     * @return BelongsTo<Role, $this>
     */
    public function assignedRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'key');
    }

    /** Has a role, such as "Teacher": users can belong to them. */
    public function isRequester(): bool
    {
        return $this->role !== self::ROLE_USER && $this->assignedRole !== null;
    }

    /** The user's role allows this (a name from Role::PERMISSIONS). */
    public function may(string $permission): bool
    {
        return $this->isRequester() && $this->assignedRole->allows($permission);
    }

    public function roleLabel(): string
    {
        return $this->isRequester() ? $this->assignedRole->name : 'User';
    }

    /**
     * Users with a role: the ones other users can belong to.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithRole(Builder $query): void
    {
        $query->whereIn('role', Role::query()->select('key'));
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

    /**
     * Pages opened in the user panel, with screen time.
     *
     * @return HasMany<PageView, $this>
     */
    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class);
    }

    /** A date shown in the user's own timezone. */
    public function localTime(?CarbonInterface $date): ?CarbonInterface
    {
        return $date?->copy()->setTimezone($this->settings->timezoneName());
    }

    /**
     * Whether the user wants this kind of email: "new_mail" (new email while
     * away), "campaigns" (a campaign finished) or "account" (plan and storage
     * reminders). Security emails always go out.
     */
    public function wantsEmail(string $kind): bool
    {
        return (bool) ($this->settings->{'notify_'.$kind} ?? true);
    }

    /** When the login email hears about new mail: instant, away or off (see UserSetting::NEW_MAIL_MODES). */
    public function newMailMode(): string
    {
        if (! $this->wantsEmail('new_mail')) {
            return 'off';
        }
        $mode = (string) ($this->settings->new_mail_mode ?? 'away');

        return array_key_exists($mode, UserSetting::NEW_MAIL_MODES) ? $mode : 'away';
    }

    /** The login email is one of the user's own mailboxes here. */
    public function loginEmailIsOwnMailbox(): bool
    {
        return $this->emailAccounts()->where('email', mb_strtolower((string) $this->email))->exists();
    }

    /**
     * Confirmed login email. One of the user's own mailboxes counts as
     * confirmed (and is marked so): the administrator created it for them.
     */
    public function hasConfirmedEmail(): bool
    {
        if ($this->hasVerifiedEmail()) {
            return true;
        }
        if ($this->loginEmailIsOwnMailbox()) {
            return $this->markEmailAsVerified();
        }

        return false;
    }

    /** "Confirm your email" link (App\Notifications\VerifyEmail). */
    public function sendEmailVerificationNotification(): void
    {
        SystemMail::send($this, new VerifyEmail);
    }

    /** "Forgot password" link (the password broker calls this). */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        SystemMail::send($this, new ResetPassword($token));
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
