<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Version-stamped cache for catalog reads. Any write to restaurants, menu items or
 * reviews bumps the version, which instantly orphans every cached list/detail
 * (no tag support needed, so it works on file, array and Redis stores alike).
 */
final class CatalogCache
{
    private const VERSION_KEY = 'catalog:version';

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    public static function bump(): void
    {
        if (! Cache::add(self::VERSION_KEY, 2)) {
            Cache::increment(self::VERSION_KEY);
        }
    }

    /** Drop one cached entry (for the current catalog version). */
    public static function forget(string $key): void
    {
        Cache::forget('catalog:v'.self::version().':'.$key);
    }

    /** Store a value under the current catalog version. */
    public static function put(string $key, int $ttlSeconds, mixed $value): void
    {
        Cache::put('catalog:v'.self::version().':'.$key, $value, $ttlSeconds);
    }

    /**
     * @return array{0: mixed, 1: bool} [value, wasCacheHit]
     */
    public static function remember(string $key, int $ttlSeconds, Closure $callback): array
    {
        $hit = true;
        $value = Cache::remember(
            'catalog:v'.self::version().':'.$key,
            $ttlSeconds,
            function () use ($callback, &$hit) {
                $hit = false;

                return $callback();
            }
        );

        return [$value, $hit];
    }
}
