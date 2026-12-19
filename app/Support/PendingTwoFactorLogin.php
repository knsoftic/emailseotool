<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/**
 * A login whose password was right and that now waits for the two-factor
 * code. Kept in the session only: nobody is logged in until the code is
 * accepted. It lasts a few minutes and allows a few wrong codes.
 */
class PendingTwoFactorLogin
{
    private const KEY = 'two_factor.login';

    public const MINUTES = 5;

    public const MAX_TRIES = 5;

    public static function start(Request $request, string $guard, Authenticatable $account, bool $remember): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::KEY, [
            'guard' => $guard,
            'id' => $account->getAuthIdentifier(),
            'remember' => $remember,
            'at' => now()->getTimestamp(),
            'tries' => 0,
        ]);
    }

    /**
     * @return array{guard: string, id: int|string, remember: bool, at: int, tries: int}|null
     *                                                                                        Null when there is none for this guard or it ran out.
     */
    public static function get(Request $request, string $guard): ?array
    {
        $pending = $request->session()->get(self::KEY);

        if (! is_array($pending) || ($pending['guard'] ?? null) !== $guard) {
            return null;
        }

        if (now()->getTimestamp() - (int) $pending['at'] > self::MINUTES * 60) {
            self::clear($request);

            return null;
        }

        return $pending;
    }

    /** Counts a wrong code; returns how many tries are left. */
    public static function failed(Request $request): int
    {
        $pending = $request->session()->get(self::KEY);
        $pending['tries'] = (int) ($pending['tries'] ?? 0) + 1;
        $request->session()->put(self::KEY, $pending);

        return max(0, self::MAX_TRIES - $pending['tries']);
    }

    public static function clear(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
