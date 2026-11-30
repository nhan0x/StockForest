<?php

namespace App\Modules\Ledger\Contracts;

use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Value\Reason;

interface LedgerPosting
{
    /** @param list<PostingLine> $lines */
    public function post(
        BusinessDate $businessDate,
        string $sourceType,
        string $sourceId,
        array $lines,
        string $actorName,
        bool $mayWriteAfterClose = false,
        ?Reason $reason = null,
    ): int;
}
