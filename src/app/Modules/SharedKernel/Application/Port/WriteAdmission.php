<?php

namespace App\Modules\SharedKernel\Application\Port;

use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Value\Reason;

final readonly class WriteAdmission
{
    public function __construct(
        public BusinessDate $day,
        public bool $afterClose,
        public ?Reason $reason = null,
    ) {}
}
