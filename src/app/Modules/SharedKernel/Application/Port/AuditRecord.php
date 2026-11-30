<?php

namespace App\Modules\SharedKernel\Application\Port;

use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Value\Reason;

final readonly class AuditRecord
{
    /**
     * @param  list<AuditChange>  $changes
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $module,
        public string $action,
        public string $subjectType,
        public string $subjectId,
        public string $subjectLabel,
        public array $changes = [],
        public ?Reason $reason = null,
        public string $category = 'data',
        public ?BusinessDate $businessDate = null,
        public bool $afterClose = false,
        public array $context = [],
        public string $actorName = 'System',
    ) {}
}
