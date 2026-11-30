<?php

namespace App\Modules\SharedKernel\Infrastructure\Time;

use App\Modules\SharedKernel\Application\Port\Clock;
use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Time\Instant;

final class SystemClock implements Clock
{
    public function now(): Instant
    {
        return Instant::now();
    }

    public function today(): BusinessDate
    {
        return BusinessDate::fromInstant($this->now());
    }
}
