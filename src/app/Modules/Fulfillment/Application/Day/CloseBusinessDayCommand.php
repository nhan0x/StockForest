<?php

namespace App\Modules\Fulfillment\Application\Day;

use App\Modules\SharedKernel\Application\Port\Command;
use App\Modules\SharedKernel\Domain\Time\BusinessDate;

final readonly class CloseBusinessDayCommand implements Command
{
    public function __construct(
        public BusinessDate $businessDate,
        public string $actorName = 'Admin',
        public ?string $note = null,
    ) {}
}
