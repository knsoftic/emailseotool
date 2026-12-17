<?php

namespace App\Support;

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

    private static function trim(int|float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ','), '0'), '.');
    }
}
