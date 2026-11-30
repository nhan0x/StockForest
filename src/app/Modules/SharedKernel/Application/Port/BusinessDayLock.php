<?php

namespace App\Modules\SharedKernel\Application\Port;

use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Value\Reason;

interface BusinessDayLock
{
    public function admit(BusinessDate $day, bool $mayWriteAfterClose = false, ?Reason $afterCloseReason = null): WriteAdmission;

    public function isClosed(BusinessDate $day): bool;
}
