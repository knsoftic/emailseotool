<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One page a student opened in the user panel, and its screen time.
 *
 * - visible_seconds: the page was in front (tab shown, window focused).
 * - active_seconds:  part of that with mouse, keyboard, scroll or touch.
 * - idle = visible - active: on screen, but nobody moving.
 */
class PageView extends Model
{
    use MassPrunable;

    public $timestamps = false;

    /** Names admins see for the pages of the user panel. */
    public const LABELS = [
        'dashboard' => 'Dashboard',
        'mail.index' => 'Webmail: email list',
        'mail.show' => 'Webmail: reading an email',
        'mail.compose' => 'Webmail: writing an email',
        'email-accounts.index' => 'My Email Accounts',
        'email-accounts.show' => 'My Email Accounts: a mailbox',
        'storage' => 'Storage',
        'marketing.contacts.index' => 'Contacts',
        'marketing.contacts.create' => 'Contacts: add',
        'marketing.contacts.edit' => 'Contacts: edit',
        'marketing.contacts.import' => 'Contacts: import',
        'marketing.contacts.import.review' => 'Contacts: import review',
        'marketing.contacts.import.store' => 'Contacts: import review',
        'marketing.templates.index' => 'Templates',
        'marketing.templates.create' => 'Templates: new',
        'marketing.templates.edit' => 'Templates: edit',
        'marketing.templates.preview' => 'Templates: preview',
        'marketing.campaigns.index' => 'Campaigns',
        'marketing.campaigns.create' => 'Campaigns: new campaign',
        'marketing.campaigns.report' => 'Campaigns: report',
        'my-users.index' => 'My Users',
        'my-users.show' => 'My Users: a user',
        'my-users.contacts' => 'My Users: contacts',
        'my-users.emails' => 'My Users: emails',
        'my-users.emails.show' => 'My Users: an email',
        'my-users.templates' => 'My Users: templates',
        'my-users.templates.show' => 'My Users: a template',
        'my-users.campaigns' => 'My Users: campaigns',
        'my-users.activity' => 'My Users: activity',
        'my-users.screen-time' => 'My Users: screen time',
        'my-users.mailbox.create' => 'My Users: ask for a mailbox',
        'account-requests.index' => 'Account Requests',
        'account-requests.create' => 'Account Requests: new request',
        'profile.edit' => 'Profile & Settings',
        'password.edit' => 'Change Password',
        'two-factor.show' => 'Two-factor login',
    ];

    protected $fillable = [
        'route',
        'path',
        'started_at',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'visible_seconds' => 'integer',
            'active_seconds' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function labelFor(?string $route, string $path): string
    {
        return self::LABELS[$route] ?? ($route ? Str::headline(str_replace('.', ' ', $route)) : $path);
    }

    public function label(): string
    {
        return self::labelFor($this->route, $this->path);
    }

    public function idleSeconds(): int
    {
        return max(0, $this->visible_seconds - $this->active_seconds);
    }

    /** From opening the page to the last report (includes time the tab was hidden). */
    public function openSeconds(): int
    {
        return max(0, (int) $this->started_at->diffInSeconds($this->last_seen_at));
    }

    /** Records older than screentime.keep_days are deleted by model:prune. */
    public function prunable(): Builder
    {
        return static::query()->where('started_at', '<', now()->subDays(config('screentime.keep_days')));
    }
}
