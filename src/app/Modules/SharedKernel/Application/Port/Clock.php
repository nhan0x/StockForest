<?php

namespace App\Modules\SharedKernel\Application\Port;

use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Time\Instant;

interface Clock
{
    public function now(): Instant;

    public function today(): BusinessDate;
}
