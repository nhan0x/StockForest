<?php

namespace App\Modules\SharedKernel;

use App\Modules\SharedKernel\Contracts\ModuleDescriptor;

final class SharedKernelModule implements ModuleDescriptor
{
    public function key(): string
    {
        return 'shared';
    }

    public function dependsOn(): array
    {
        return [];
    }

    public function serviceProvider(): string
    {
        return SharedKernelServiceProvider::class;
    }

    public function filamentPlugin(): ?string
    {
        return null;
    }

    public function navigationGroup(): ?string
    {
        return null;
    }
}
