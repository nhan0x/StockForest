<?php

namespace App\Modules\SharedKernel;

use App\Modules\SharedKernel\Application\Port\CacheStore;
use App\Modules\SharedKernel\Application\Port\Clock;
use App\Modules\SharedKernel\Application\Port\CommandBus;
use App\Modules\SharedKernel\Application\Port\QueryBus;
use App\Modules\SharedKernel\Application\Port\UnitOfWork;
use App\Modules\SharedKernel\Console\CreateAdminCommand;
use App\Modules\SharedKernel\Console\SyncEnvAdminCommand;
use App\Modules\SharedKernel\Infrastructure\Bus\LaravelCommandBus;
use App\Modules\SharedKernel\Infrastructure\Bus\LaravelQueryBus;
use App\Modules\SharedKernel\Infrastructure\Cache\LaravelCacheStore;
use App\Modules\SharedKernel\Infrastructure\ModuleServiceProvider;
use App\Modules\SharedKernel\Infrastructure\Persistence\TransactionalUnitOfWork;
use App\Modules\SharedKernel\Infrastructure\Time\SystemClock;

final class SharedKernelServiceProvider extends ModuleServiceProvider
{
    protected function moduleDir(): string
    {
        return __DIR__;
    }

    protected function moduleKey(): string
    {
        return 'shared';
    }

    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(UnitOfWork::class, TransactionalUnitOfWork::class);
        $this->app->singleton(CacheStore::class, LaravelCacheStore::class);
        $this->app->singleton(CommandBus::class, LaravelCommandBus::class);
        $this->app->singleton(QueryBus::class, LaravelQueryBus::class);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([
                CreateAdminCommand::class,
                SyncEnvAdminCommand::class,
            ]);
        }
    }
}
