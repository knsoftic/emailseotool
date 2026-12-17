<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Mailbox passwords in the format Dovecot checks directly:
 * {SHA512-CRYPT}$6$rounds=5000$<salt>$<hash>
 */
class MailboxPassword
{
    private const PREFIX = '{SHA512-CRYPT}';

    /** Random password without look-alike characters (no 0/O, 1/l/I). */
    public static function generate(int $length = 16): string
    {
        $alphabet = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;

        do {
            $password = '';
            for ($i = 0; $i < $length; $i++) {
                $password .= $alphabet[random_int(0, $max)];
            }
        } while (! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password) || ! preg_match('/\d/', $password));

        return $password;
    }

    public static function hash(string $plain): string
    {
        $salt = Str::random(16); // letters and digits only, valid for crypt()

        return self::PREFIX.crypt($plain, '$6$rounds=5000$'.$salt.'$');
    }

    public static function verify(string $plain, string $hash): bool
    {
        if (! str_starts_with($hash, self::PREFIX)) {
            return false;
        }

        $crypted = substr($hash, strlen(self::PREFIX));

        return hash_equals($crypted, crypt($plain, $crypted));
    }
}
