<?php

namespace App\Modules\Catalog;

use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Infrastructure\Contract\CachedProductCatalog;
use App\Modules\SharedKernel\Infrastructure\ModuleServiceProvider;

final class CatalogServiceProvider extends ModuleServiceProvider
{
    protected function moduleDir(): string
    {
        return __DIR__;
    }

    protected function moduleKey(): string
    {
        return 'catalog';
    }

    public function register(): void
    {
        $this->app->singleton(ProductCatalog::class, CachedProductCatalog::class);
    }
}
