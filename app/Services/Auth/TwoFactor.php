<?php

namespace App\Services\Auth;

use App\Models\Admin;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-factor login (Phase 8): time-based codes (TOTP, RFC 6238) from an
 * authenticator app such as Google Authenticator or Microsoft Authenticator,
 * plus one-time recovery codes for a lost phone.
 *
 * Codes are accepted 30 seconds either side of the server clock, and each
 * code only once. Recovery codes are kept as keyed hashes; the plain codes
 * are shown one time only.
 */
class TwoFactor
{
    public const RECOVERY_CODES = 8;

    /** Letters and digits that cannot be confused with each other. */
    private const RECOVERY_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    private readonly Google2FA $google2fa;

    public function __construct()
    {
        $this->google2fa = new Google2FA;
        $this->google2fa->setWindow(1);
    }

    /** A new random secret (160 bits, base32). */
    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** The QR code an authenticator app scans, as inline SVG. */
    public function qrCodeSvg(User|Admin $account, string $secret): string
    {
        $url = $this->google2fa->getQRCodeUrl((string) config('app.name'), $account->email, $secret);

        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($url);

        // Drop the XML declaration so the SVG can sit inside the page.
        return trim((string) preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }

    /** The secret in groups of four, easier to type by hand. */
    public function formatSecret(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    /**
     * Checks a code while the secret is being set up.
     *
     * @return int|null The time step of the code, or null when it is wrong.
     */
    public function checkSetupCode(string $secret, string $code): ?int
    {
        $code = $this->digits($code);
        if ($code === null) {
            return null;
        }

        // An old step of 0 makes the library return the matching step instead of true.
        $step = $this->google2fa->verifyKeyNewer($secret, $code, 0);

        return is_int($step) ? $step : null;
    }

    /**
     * Switches two-factor login on with a confirmed secret.
     *
     * @return list<string> The recovery codes, to be shown once.
     */
    public function enable(User|Admin $account, string $secret, int $step): array
    {
        $codes = $this->makeRecoveryCodes();

        $account->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map($this->hash(...), $codes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();

        return $codes;
    }

    public function disable(User|Admin $account): void
    {
        $account->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /**
     * New recovery codes; the old ones stop working.
     *
     * @return list<string>
     */
    public function newRecoveryCodes(User|Admin $account): array
    {
        $codes = $this->makeRecoveryCodes();
        $account->forceFill(['two_factor_recovery_codes' => array_map($this->hash(...), $codes)])->save();

        return $codes;
    }

    /**
     * Login: a 6-digit code from the app, or one of the recovery codes.
     *
     * @return 'code'|'recovery'|null What was accepted; null when nothing was.
     */
    public function verify(User|Admin $account, string $input): ?string
    {
        if (! $account->hasTwoFactor()) {
            return null;
        }

        return DB::transaction(function () use ($account, $input) {
            // Read the row again under a lock so two requests cannot use the same code.
            $fresh = $account->newQuery()->whereKey($account->getKey())->lockForUpdate()->first();
            if ($fresh === null || ! $fresh->hasTwoFactor()) {
                return null;
            }

            $code = $this->digits($input);
            if ($code !== null) {
                $step = $this->google2fa->verifyKeyNewer($fresh->two_factor_secret, $code, $fresh->two_factor_last_step ?? 0);
                if (! is_int($step)) {
                    return null;
                }
                $fresh->forceFill(['two_factor_last_step' => $step])->save();
                $account->setRawAttributes($fresh->getAttributes(), true);

                return 'code';
            }

            $hash = $this->hash($input);
            $left = $fresh->two_factor_recovery_codes ?? [];
            foreach ($left as $i => $stored) {
                if (hash_equals((string) $stored, $hash)) {
                    unset($left[$i]);
                    $fresh->forceFill(['two_factor_recovery_codes' => array_values($left)])->save();
                    $account->setRawAttributes($fresh->getAttributes(), true);

                    return 'recovery';
                }
            }

            return null;
        });
    }

    /** "123 456" → "123456"; null when it is not a 6-digit code. */
    private function digits(string $input): ?string
    {
        $code = preg_replace('/\s+/', '', $input);

        return preg_match('/^\d{6}$/', (string) $code) ? $code : null;
    }

    /**
     * @return list<string> Codes like "k7m2p-x9q4r".
     */
    private function makeRecoveryCodes(): array
    {
        $codes = [];
        while (count($codes) < self::RECOVERY_CODES) {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= self::RECOVERY_ALPHABET[random_int(0, strlen(self::RECOVERY_ALPHABET) - 1)];
            }
            $codes[substr($code, 0, 5).'-'.substr($code, 5)] = true;
        }

        return array_keys($codes);
    }

    /** Keyed hash of a recovery code; case, spaces and dashes do not matter. */
    private function hash(string $code): string
    {
        $normal = Str::lower((string) preg_replace('/[^a-zA-Z0-9]/', '', $code));

        return hash_hmac('sha256', $normal, (string) config('app.key'));
    }
}
