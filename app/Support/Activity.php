<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Writes the user's activity for the admin (teacher). A failure here is
 * reported but never stops what the user was doing.
 */
class Activity
{
    public static function record(User $user, string $action, string $description): void
    {
        rescue(fn () => $user->activityLogs()->create([
            'action' => $action,
            'description' => Str::limit(trim(preg_replace('/\s+/u', ' ', $description) ?? $description), 250),
            'by_admin' => Impersonation::active(),
        ]));
    }
}
