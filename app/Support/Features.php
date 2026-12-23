<?php

namespace App\Support;

use App\Models\FeatureFlag;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Features that start in beta: only users the admin made beta testers see
 * them, until the admin makes a feature public (Admin > Beta Features).
 */
final class Features
{
    public const DOMAIN_METRICS = 'domain-metrics';

    /** @var array<string, array{name: string, description: string, icon: string, route: string}> */
    public const ALL = [
        self::DOMAIN_METRICS => [
            'name' => 'Domain authority checker',
            'description' => 'Checks any website\'s DA, PA and spam score (Moz), DR (Ahrefs) and Open PageRank.',
            'icon' => 'bi-speedometer2',
            'route' => 'seo.domain-metrics.index',
        ],
    ];

    private const CACHE_KEY = 'feature-flags';

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::ALL);
    }

    public static function isPublic(string $key): bool
    {
        $public = Cache::rememberForever(self::CACHE_KEY, fn () => FeatureFlag::query()->where('is_public', true)->pluck('key')->all());

        return in_array($key, $public, true);
    }

    public static function canUse(?User $user, string $key): bool
    {
        return self::exists($key) && (self::isPublic($key) || ($user !== null && $user->is_beta_tester));
    }

    /**
     * The features this user can open, for the menu.
     *
     * @return array<string, array{name: string, description: string, icon: string, route: string, public: bool}>
     */
    public static function forUser(User $user): array
    {
        $list = [];
        foreach (self::ALL as $key => $feature) {
            if (self::canUse($user, $key)) {
                $list[$key] = $feature + ['public' => self::isPublic($key)];
            }
        }

        return $list;
    }

    public static function setPublic(string $key, bool $public): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], [
            'is_public' => $public,
            'made_public_at' => $public ? now() : null,
        ]);
        Cache::forget(self::CACHE_KEY);
    }
}
