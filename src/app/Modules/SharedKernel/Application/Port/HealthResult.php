<?php

namespace App\Modules\SharedKernel\Application\Port;

final readonly class HealthResult
{
    public function __construct(
        public string $name,
        public string $status, // ok | warn | fail
        public string $detail = '',
    ) {}
}
