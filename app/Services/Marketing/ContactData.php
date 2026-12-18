<?php

namespace App\Services\Marketing;

/**
 * Turns what users type or import (URLs, email lists, "1,200", "$150", "45k")
 * into the values stored on a contact.
 */
final class ContactData
{
    /**
     * "Example.com/blog" → ['website' => 'https://example.com/blog', 'domain' => 'example.com'].
     * Null when it is not a web address.
     *
     * @return array{website: string, domain: string}|null
     */
    public static function website(?string $input): ?array
    {
        $value = trim((string) $input);
        if ($value === '' || preg_match('/\s/', $value)) {
            return null;
        }

        $url = preg_match('#^[a-z][a-z0-9+.-]*://#i', $value) ? $value : 'https://'.$value;
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        if (preg_match('/[^\x20-\x7e]/', $host) && function_exists('idn_to_ascii')) {
            $host = (string) idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        }

        if (! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $host)) {
            return null;
        }

        $domain = preg_replace('/^www\./', '', $host) ?? $host;
        $website = strlen($url) <= 255 ? $url : "{$scheme}://{$host}";

        return ['website' => $website, 'domain' => $domain];
    }

    /**
     * Splits on commas, semicolons, spaces and new lines; lowercases and removes
     * doubles. "Name <a@b.com>" and "mailto:a@b.com" are understood.
     *
     * @param  string|list<string>|null  $input
     * @return array{valid: list<string>, invalid: list<string>}
     */
    public static function emails(string|array|null $input): array
    {
        $text = is_array($input) ? implode("\n", $input) : (string) $input;
        // "Sara Khan <sara@x.com>" → "sara@x.com" (names never hold commas, semicolons or new lines)
        $text = preg_replace('/(?:"[^"]*"|[^,;<>\n]*?)\s*<([^<>\s]+@[^<>\s]+)>/', '$1', $text) ?? $text;

        $valid = [];
        $invalid = [];

        foreach (preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $email = strtolower(trim(preg_replace('/^mailto:/i', '', $part) ?? $part, " \t\"'<>()[]"));
            if ($email === '') {
                continue;
            }

            if (strlen($email) <= 191 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $valid[$email] = $email;
            } else {
                $invalid[$part] = $part;
            }
        }

        return ['valid' => array_values($valid), 'invalid' => array_values($invalid)];
    }

    /**
     * Whole number from "1,200", "45k", "1.2M", "15%". Null when empty or not a number.
     */
    public static function integer(mixed $input): ?int
    {
        $value = strtolower(str_replace([',', ' ', '%', "\u{a0}"], '', trim((string) $input)));
        if ($value === '') {
            return null;
        }

        if (! preg_match('/^(\d+(?:\.\d+)?)([km]?)$/', $value, $m)) {
            return null;
        }

        $number = (float) $m[1] * match ($m[2]) {
            'k' => 1_000,
            'm' => 1_000_000,
            default => 1,
        };

        return $number > 4_000_000_000 ? null : (int) round($number);
    }

    /**
     * Price from "$150", "150 USD", "1,250.50". Null when empty or not a number.
     */
    public static function price(mixed $input): ?string
    {
        $value = preg_replace('/[^\d.,]/', '', (string) $input) ?? '';
        $value = str_replace(',', '', $value);

        if ($value === '' || ! is_numeric($value) || (float) $value > 99_999_999) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    /** "Hot", "HOT lead" → hot; anything unknown → null. */
    public static function status(mixed $input): ?string
    {
        $value = strtolower(trim((string) $input));

        foreach (['hot', 'warm', 'cold'] as $status) {
            if (str_contains($value, $status)) {
                return $status;
            }
        }

        return null;
    }

    /** "Do-follow", "DF", "yes" → dofollow; "No follow", "NF", "no" → nofollow. */
    public static function linkType(mixed $input): ?string
    {
        $value = preg_replace('/[^a-z]/', '', strtolower((string) $input)) ?? '';

        return match (true) {
            $value === '' => null,
            str_starts_with($value, 'no'), $value === 'nf' => 'nofollow',
            str_starts_with($value, 'do'), in_array($value, ['df', 'yes', 'y', 'true'], true) => 'dofollow',
            default => null,
        };
    }

    /** "Guest Post", "GP" → guest_post; "Link insertion", "LI", "niche edit" → link_insertion; "Both", "GP + LI" → both. */
    public static function postType(mixed $input): ?string
    {
        $value = preg_replace('/[^a-z]/', '', strtolower((string) $input)) ?? '';
        $guest = str_contains($value, 'guest') || str_contains($value, 'gp') || str_contains($value, 'sponsored') || $value === 'post';
        $insertion = str_contains($value, 'insert') || str_contains($value, 'nicheedit') || str_contains($value, 'li') && strlen($value) <= 4;

        return match (true) {
            $value === '' => null,
            $value === 'both' || $value === 'all' || ($guest && $insertion) => 'both',
            $insertion => 'link_insertion',
            $guest => 'guest_post',
            default => null,
        };
    }

    /** Free text (site name, notes, niche): one line, trimmed, max length. */
    public static function label(mixed $input, int $max = 80): ?string
    {
        $value = trim(preg_replace('/\s+/', ' ', (string) $input) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
