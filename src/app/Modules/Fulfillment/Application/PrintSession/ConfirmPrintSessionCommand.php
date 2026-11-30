<?php

namespace App\Modules\Fulfillment\Application\PrintSession;

use App\Modules\SharedKernel\Application\Port\Command;
use App\Modules\SharedKernel\Application\Port\ConcernsBusinessDate;
use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Value\Reason;

final readonly class ConfirmPrintSessionCommand implements Command, ConcernsBusinessDate
{
    public function __construct(
        public string $sessionId,
        public BusinessDate $businessDate,
        public string $actorName = 'Admin',
        public bool $afterClose = false,
        public ?Reason $reason = null,
    ) {}

    public function businessDate(): BusinessDate
    {
        return $this->businessDate;
    }

    public function mayWriteAfterClose(): bool
    {
        return $this->afterClose;
    }

    public function afterCloseReason(): ?Reason
    {
        return $this->reason;
    }
}
