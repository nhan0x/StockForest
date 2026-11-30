<?php

namespace App\Modules\SharedKernel\Infrastructure\Cache;

use App\Modules\SharedKernel\Application\Port\CacheStore;
use Illuminate\Support\Facades\Cache;

/**
 * Lớp cache tối ưu cho Redis (hỗ trợ cả array/file khi dev/test).
 * Dùng namespace version key để vô hiệu hoá nhóm cache tức thì (O(1)) trên Redis
 * mà không cần KEYS/SCAN gây block Redis server.
 */
final class LaravelCacheStore implements CacheStore
{
    public function remember(string $namespace, string $key, callable $resolver, ?int $ttlSeconds = null): mixed
    {
        $ttl = $ttlSeconds ?? (int) config('sf.cache.ttl_seconds', 300);
        $fullKey = $this->buildKey($namespace, $key);

        return Cache::remember($fullKey, $ttl, $resolver);
    }

    public function invalidateNamespace(string $namespace): void
    {
        $versionKey = $this->versionKey($namespace);
        Cache::add($versionKey, 1);
        Cache::increment($versionKey);
    }

    public function forget(string $namespace, string $key): void
    {
        Cache::forget($this->buildKey($namespace, $key));
    }

    public function driverName(): string
    {
        return (string) config('cache.default', 'array');
    }

    private function buildKey(string $namespace, string $key): string
    {
        $prefix = (string) config('sf.cache.prefix', 'sf');
        $version = (int) Cache::get($this->versionKey($namespace), 1);

        return "{$prefix}:{$namespace}:v{$version}:{$key}";
    }

    private function versionKey(string $namespace): string
    {
        $prefix = (string) config('sf.cache.prefix', 'sf');

        return "{$prefix}:ns_ver:{$namespace}";
    }
}
