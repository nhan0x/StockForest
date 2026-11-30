<?php

namespace App\Modules\SharedKernel\Application\Port;

use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Value\Reason;

interface ConcernsBusinessDate
{
    public function businessDate(): BusinessDate;

    public function mayWriteAfterClose(): bool;

    public function afterCloseReason(): ?Reason;
}
