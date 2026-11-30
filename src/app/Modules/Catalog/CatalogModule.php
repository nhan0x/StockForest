<?php

namespace App\Modules\Catalog;

use App\Modules\SharedKernel\Contracts\ModuleDescriptor;

final class CatalogModule implements ModuleDescriptor
{
    public function key(): string
    {
        return 'catalog';
    }

    public function dependsOn(): array
    {
        return ['shared'];
    }

    public function serviceProvider(): string
    {
        return CatalogServiceProvider::class;
    }

    public function filamentPlugin(): ?string
    {
        return null;
    }

    public function navigationGroup(): ?string
    {
        return 'Báo cáo và quản trị';
    }
}
