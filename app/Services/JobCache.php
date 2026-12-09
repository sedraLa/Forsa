<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class JobCache
{
    const TTL     = 600;
    const VERSION = 'jobs_cache_version';

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION, 1);
    }

    public static function invalidate(): void
    {
        Cache::add(self::VERSION, 1);
        Cache::increment(self::VERSION);
    }

    public static function listingKey(array $params): string
    {
        ksort($params);
        return 'jobs_v' . self::version() . '_list_' . md5(serialize($params));
    }

    public static function detailKey(string $slug): string
    {
        return 'jobs_v' . self::version() . '_slug_' . $slug;
    }
}
