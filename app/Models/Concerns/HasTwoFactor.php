<?php

namespace App\Models\Concerns;

use Illuminate\Support\Carbon;

/**
 * Two-factor login (Phase 8) for users and admins: an authenticator app code
 * after the password. The columns are written only by
 * App\Services\Auth\TwoFactor, never by mass assignment.
 *
 * @property string|null $two_factor_secret Encrypted base32 secret.
 * @property list<string>|null $two_factor_recovery_codes Hashes of the unused recovery codes.
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step Time step of the last accepted code.
 */
trait HasTwoFactor
{
    public function initializeHasTwoFactor(): void
    {
        $this->mergeCasts([
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
        ]);

        $this->hidden = array_values(array_unique(array_merge($this->hidden, [
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_last_step',
        ])));
    }

    /** Two-factor login is switched on (set up and confirmed with a code). */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    /** Unused recovery codes left. */
    public function recoveryCodesLeft(): int
    {
        return count($this->two_factor_recovery_codes ?? []);
    }
}
