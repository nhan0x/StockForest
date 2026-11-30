<?php

namespace App\Modules\Ledger;

use App\Modules\SharedKernel\Contracts\ModuleDescriptor;

final class LedgerModule implements ModuleDescriptor
{
    public function key(): string
    {
        return 'ledger';
    }

    public function dependsOn(): array
    {
        return ['shared', 'catalog'];
    }

    public function serviceProvider(): string
    {
        return LedgerServiceProvider::class;
    }

    public function filamentPlugin(): ?string
    {
        return null;
    }

    public function navigationGroup(): ?string
    {
        return 'Kho và kiểm kho';
    }
}
