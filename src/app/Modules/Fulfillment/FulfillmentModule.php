<?php

namespace App\Modules\Fulfillment;

use App\Modules\SharedKernel\Contracts\ModuleDescriptor;

final class FulfillmentModule implements ModuleDescriptor
{
    public function key(): string
    {
        return 'fulfillment';
    }

    public function dependsOn(): array
    {
        return ['shared', 'catalog', 'ledger'];
    }

    public function serviceProvider(): string
    {
        return FulfillmentServiceProvider::class;
    }

    public function filamentPlugin(): ?string
    {
        return null;
    }

    public function navigationGroup(): ?string
    {
        return 'Làm việc hằng ngày';
    }
}
