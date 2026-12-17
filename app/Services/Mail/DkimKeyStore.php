<?php

namespace App\Services\Mail;

use App\Models\Domain;
use Illuminate\Support\Facades\Cache;

/**
 * Writes each domain's DKIM private key where Rspamd reads it, plus the map of
 * domain -> selector. Rspamd signs mail from a domain only when its key file exists.
 *
 * The folder (made by the install script) belongs to the web user with group
 * _rspamd; keys are written 0640 so only those two can read them.
 */
class DkimKeyStore
{
    public const LAST_RUN_KEY = 'mail-dkim:last-run';

    private const NAME = '/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/';

    public function enabled(): bool
    {
        return filled(config('mailserver.dkim_key_path'));
    }

    /**
     * Brings the folder in line with the domains table.
     *
     * @return array{written: int, unchanged: int, removed: int}
     *
     * @throws MailServerException
     */
    public function sync(): array
    {
        $dir = $this->directory();
        $stats = ['written' => 0, 'unchanged' => 0, 'removed' => 0];
        $wanted = [];
        $map = '';

        foreach (Domain::orderBy('name')->get() as $domain) {
            if (! $domain->dkim_private_key
                || ! preg_match(self::NAME, $domain->name)
                || ! preg_match(self::NAME, (string) $domain->dkim_selector)) {
                continue;
            }

            $file = "{$domain->name}.{$domain->dkim_selector}.key";
            $wanted[$file] = true;
            $map .= "{$domain->name} {$domain->dkim_selector}\n";

            $this->put("{$dir}/{$file}", $domain->dkim_private_key) ? $stats['written']++ : $stats['unchanged']++;
        }

        // Keys of deleted domains (or an old selector) are removed.
        foreach (glob("{$dir}/*.key") ?: [] as $path) {
            if (! isset($wanted[basename($path)])) {
                @unlink($path) && $stats['removed']++;
            }
        }

        $this->put("{$dir}/selectors.map", $map);
        Cache::forever(self::LAST_RUN_KEY, ['at' => now()->toIso8601String()] + $stats);

        return $stats;
    }

    private function directory(): string
    {
        $dir = rtrim((string) config('mailserver.dkim_key_path'), '/');

        if ($dir === '') {
            throw new MailServerException('MAIL_DKIM_KEY_PATH is not set in .env.');
        }

        if (! is_dir($dir) || ! is_writable($dir)) {
            throw new MailServerException("The DKIM key folder {$dir} does not exist or is not writable by this user.");
        }

        return $dir;
    }

    /** Writes the file when its content changed. Returns true when written. */
    private function put(string $path, string $content): bool
    {
        if (is_file($path) && @file_get_contents($path) === $content) {
            return false;
        }

        $tmp = $path.'.tmp';
        if (@file_put_contents($tmp, $content) === false) {
            throw new MailServerException("Could not write {$tmp}.");
        }

        @chmod($tmp, 0640);

        if (! @rename($tmp, $path)) {
            @unlink($tmp);

            throw new MailServerException("Could not write {$path}.");
        }

        return true;
    }
}
