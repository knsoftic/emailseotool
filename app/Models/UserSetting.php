<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's preferences: light/dark theme, timezone and which emails they get.
 */
class UserSetting extends Model
{
    /** When the login email gets told about new mail. */
    public const NEW_MAIL_MODES = [
        'instant' => 'Every new email, right away',
        'away' => 'Only when I am away from the panel',
        'off' => 'Never',
    ];

    public const THEMES = [
        'system' => 'Same as my device',
        'light' => 'Light',
        'dark' => 'Dark',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'theme',
        'timezone',
        'notify_new_mail',
        'new_mail_mode',
        'notify_campaigns',
        'notify_account',
        'guide_hidden',
    ];

    protected $attributes = [
        'theme' => 'system',
        'notify_new_mail' => true,
        'new_mail_mode' => 'away',
        'notify_campaigns' => true,
        'notify_account' => true,
        'guide_hidden' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'notify_new_mail' => 'boolean',
            'notify_campaigns' => 'boolean',
            'notify_account' => 'boolean',
            'guide_hidden' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The timezone to show dates in (falls back to the panels' display timezone). */
    public function timezoneName(): string
    {
        return $this->timezone ?: Format::displayTimezone();
    }
}
