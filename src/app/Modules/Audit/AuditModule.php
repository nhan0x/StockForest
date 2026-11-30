<?php

namespace App\Modules\Audit;

use App\Modules\SharedKernel\Contracts\ModuleDescriptor;

final class AuditModule implements ModuleDescriptor
{
    public function key(): string
    {
        return 'audit';
    }

    public function dependsOn(): array
    {
        return ['shared'];
    }

    public function serviceProvider(): string
    {
        return AuditServiceProvider::class;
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
