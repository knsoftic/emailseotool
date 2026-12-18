<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Human-readable sizes for the panels.
 */
class Format
{
    /** 512 → "512 MB", 2048 → "2 GB", 1536 → "1.5 GB" */
    public static function megabytes(int|float $mb): string
    {
        if ($mb >= 1024) {
            return self::trim($mb / 1024).' GB';
        }

        return self::trim($mb).' MB';
    }

    /** 0 → "0 B", 1536 → "1.5 KB", ... up to TB */
    public static function bytes(int|float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return self::trim($bytes).' '.$units[$i];
    }

    /** 950 → "950", 25000 → "25K", 1250000 → "1.3M" */
    public static function compact(int|float $number): string
    {
        return match (true) {
            $number >= 1_000_000 => self::trim(round($number / 1_000_000, 1)).'M',
            $number >= 1_000 => self::trim(round($number / 1_000, 1)).'K',
            default => (string) (int) $number,
        };
    }

    /** Date of an email in a list: "14:05" today, "3 Dec" this year, "03/12/2025" before. */
    public static function mailDate(?CarbonInterface $date, User $user): string
    {
        if ($date === null) {
            return '';
        }

        $local = $user->localTime($date);
        $now = $user->localTime(now());

        return match (true) {
            $local->isSameDay($now) => $local->format('H:i'),
            $local->isSameYear($now) => $local->format('j M'),
            default => $local->format('d/m/Y'),
        };
    }

    private static function trim(int|float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ','), '0'), '.');
    }
}
