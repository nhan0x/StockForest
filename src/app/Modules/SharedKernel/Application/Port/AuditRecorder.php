<?php

namespace App\Modules\SharedKernel\Application\Port;

interface AuditRecorder
{
    public function record(AuditRecord $record): void;

    public function countInCurrentTransaction(): int;

    public function resetTransactionCounter(): void;
}
