<?php

namespace App\Modules\Fulfillment\Application\PrintSession;

use App\Modules\Fulfillment\Infrastructure\Persistence\PrintSession\PrintSessionRecord;
use App\Modules\Ledger\Contracts\LedgerPosting;
use App\Modules\Ledger\Contracts\PostingLine;
use App\Modules\SharedKernel\Application\Port\AuditChange;
use App\Modules\SharedKernel\Application\Port\AuditRecord;
use App\Modules\SharedKernel\Application\Port\AuditRecorder;
use App\Modules\SharedKernel\Application\Port\CacheStore;
use App\Modules\SharedKernel\Application\Port\Clock;
use App\Modules\SharedKernel\Application\Port\UnitOfWork;
use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;

/**
 * Lát cắt dọc chuẩn CONTRACT mục 4 (MODULE-MAP mục 4):
 * Khoá dòng phiên (FOR UPDATE) -> trừ tồn sổ kho trong cùng giao dịch -> ghi Audit -> vô hiệu hoá Redis cache sau commit.
 */
final class ConfirmPrintSessionHandler
{
    public function __construct(
        private readonly LedgerPosting $ledgerPosting,
        private readonly Clock $clock,
        private readonly AuditRecorder $audit,
        private readonly CacheStore $cache,
        private readonly UnitOfWork $uow,
    ) {}

    public function __invoke(ConfirmPrintSessionCommand $command): int
    {
        /** @var PrintSessionRecord|null $session */
        $session = PrintSessionRecord::query()
            ->whereKey($command->sessionId)
            ->lockForUpdate()
            ->with('lines')
            ->first();

        if ($session === null) {
            throw new DomainException(SharedError::ValidationFailed, "Không tìm thấy phiên [{$command->sessionId}].");
        }

        if ($session->business_date !== $command->businessDate->value) {
            throw new DomainException(
                SharedError::ValidationFailed,
                "Ngày xác nhận [{$command->businessDate->value}] không khớp ngày của phiên [{$session->business_date}]."
            );
        }

        if ($session->status === 'confirmed') {
            throw new DomainException(SharedError::DuplicateSource, "Phiên [{$session->code}] đã được xác nhận xuất kho trước đó.");
        }

        $grouped = [];
        foreach ($session->lines as $line) {
            $grouped[$line->product_key] = ($grouped[$line->product_key] ?? 0) + (int) $line->units;
        }

        if ($grouped === []) {
            throw new DomainException(SharedError::ValidationFailed, "Phiên [{$session->code}] không có dòng sản phẩm nào để xuất kho.");
        }

        $postingLines = [];
        foreach ($grouped as $productKey => $units) {
            $postingLines[] = new PostingLine($productKey, -$units, 'order_export');
        }

        $revision = $session->confirmation_revision + 1;
        $sourceId = $revision === 1 ? $session->code : "{$session->code}~{$revision}";

        $posted = $this->ledgerPosting->post(
            businessDate: $command->businessDate,
            sourceType: 'print_session',
            sourceId: $sourceId,
            lines: $postingLines,
            actorName: $command->actorName,
            mayWriteAfterClose: $command->afterClose,
            reason: $command->reason,
        );

        $oldStatus = $session->status;
        $session->update([
            'status' => 'confirmed',
            'confirmed_by' => $command->actorName,
            'confirmed_at' => $this->clock->now()->toUtcString(),
            'confirmation_revision' => $revision,
        ]);

        $cache = $this->cache;
        $this->uow->afterCommit(static fn () => $cache->invalidateNamespace(SubmitPrintSessionHandler::CACHE_NS));

        $this->audit->record(new AuditRecord(
            module: 'fulfillment',
            action: 'confirm_export',
            subjectType: 'print_session',
            subjectId: $session->id,
            subjectLabel: "Phiên {$session->session_number} · {$session->code}",
            changes: [new AuditChange('status', $oldStatus, 'confirmed')],
            reason: $command->reason,
            businessDate: $command->businessDate,
            afterClose: $command->afterClose,
            context: ['ledger_lines_posted' => $posted, 'source_id' => $sourceId],
            actorName: $command->actorName,
        ));

        return $posted;
    }
}
