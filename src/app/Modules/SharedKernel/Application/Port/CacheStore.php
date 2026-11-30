<?php

namespace App\Modules\SharedKernel\Application\Port;

interface CacheStore
{
    public function remember(string $namespace, string $key, callable $resolver, ?int $ttlSeconds = null): mixed;

    public function invalidateNamespace(string $namespace): void;

    public function forget(string $namespace, string $key): void;

    public function driverName(): string;
}
