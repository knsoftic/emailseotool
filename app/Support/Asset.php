<?php

namespace App\Support;

/**
 * URL of a file in public/ with its change time as a version, so browsers load
 * the new file right after a deploy instead of a cached old one.
 */
class Asset
{
    public static function url(string $path): string
    {
        $file = public_path($path);
        $version = is_file($file) ? filemtime($file) : false;

        return asset($path).($version ? '?v='.$version : '');
    }
}
