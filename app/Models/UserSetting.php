<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's preferences: light/dark theme and timezone.
 */
class UserSetting extends Model
{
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
    ];

    protected $attributes = [
        'theme' => 'system',
    ];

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
