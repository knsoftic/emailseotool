<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * "Login as user": an admin opens the user panel as one of the users.
 *
 * Both guards share one session, so the admin stays logged in to /admin the
 * whole time. The user's own data is never touched: no last-login update and
 * no change to their "remember me" token, so their devices stay logged in.
 */
class Impersonation
{
    public const SESSION_KEY = 'impersonation';

    public static function start(Admin $admin, User $user): void
    {
        // No "remember me": the user session ends with the admin's session.
        Auth::guard('web')->login($user);

        session()->put(self::SESSION_KEY, [
            'admin_id' => (int) $admin->getKey(),
            'user_id' => (int) $user->getKey(),
        ]);

        // The dashboard shows the user's own last login, not this visit.
        if ($user->last_login_at !== null) {
            session()->put('previous_login', [
                'at' => $user->last_login_at->toIso8601String(),
                'ip' => $user->last_login_ip,
            ]);
        } else {
            session()->forget('previous_login');
        }
    }

    /** The active admin behind the current user session, or null. */
    public static function admin(): ?Admin
    {
        $data = session(self::SESSION_KEY);
        $user = Auth::guard('web')->user();
        $admin = Auth::guard('admin')->user();

        if (! is_array($data) || $user === null || ! $admin instanceof Admin || ! $admin->is_active) {
            return null;
        }

        $matches = (int) ($data['user_id'] ?? 0) === (int) $user->getKey()
            && (int) ($data['admin_id'] ?? 0) === (int) $admin->getKey();

        return $matches ? $admin : null;
    }

    public static function active(): bool
    {
        return self::admin() !== null;
    }

    /** Whether the session still holds a "login as user" (valid or not). */
    public static function started(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    /**
     * Ends it: logs out of the user panel only (this browser) and returns the
     * id of the user it was for, or null if there was none.
     */
    public static function stop(): ?int
    {
        $data = session()->pull(self::SESSION_KEY);

        if (! is_array($data)) {
            return null;
        }

        // logoutCurrentDevice() keeps the user's "remember me" token, so the
        // user's own devices stay logged in (logout() would reset it).
        Auth::guard('web')->logoutCurrentDevice();
        session()->forget('previous_login');

        return isset($data['user_id']) ? (int) $data['user_id'] : null;
    }
}
