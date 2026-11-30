<?php

namespace App\Modules\Audit\Infrastructure\Persistence\Trail;

use App\Modules\SharedKernel\Application\Port\AuditChange;
use App\Modules\SharedKernel\Application\Port\AuditRecord;
use App\Modules\SharedKernel\Application\Port\AuditRecorder;
use App\Modules\SharedKernel\Application\Port\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Nhật ký chỉ-thêm có chuỗi băm SHA-256 (ADR-0004 & CONTRACT mục 6.2).
 */
final class DbAuditRecorder implements AuditRecorder
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    private const PG_CHAIN_LOCK_ID = 7302001;

    private int $txCount = 0;

    public function __construct(private readonly Clock $clock) {}

    public function record(AuditRecord $record): void
    {
        if (DB::getDriverName() === 'pgsql' && DB::transactionLevel() > 0) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [self::PG_CHAIN_LOCK_ID]);
        }

        $prevHash = (string) (DB::table('audit_entries')->orderByDesc('seq')->value('entry_hash') ?? self::GENESIS_HASH);
        $occurredAt = $this->clock->now()->toUtcString();

        $changes = array_map(
            static fn (AuditChange $c): array => ['field' => $c->field, 'old' => $c->old, 'new' => $c->new],
            $record->changes
        );

        $payload = [
            'module' => $record->module,
            'action' => $record->action,
            'category' => $record->category,
            'actor_name' => $record->actorName,
            'subject_type' => $record->subjectType,
            'subject_id' => $record->subjectId,
            'subject_label' => $record->subjectLabel,
            'business_date' => $record->businessDate?->value,
            'after_close' => $record->afterClose,
            'reason' => $record->reason?->value,
            'changes' => $changes,
            'context' => $record->context,
            'occurred_at' => $occurredAt,
        ];

        $entryHash = self::computeHash($prevHash, $payload);

        AuditEntryRecord::create($payload + [
            'prev_hash' => $prevHash,
            'entry_hash' => $entryHash,
        ]);

        $this->txCount++;
    }

    public function countInCurrentTransaction(): int
    {
        return $this->txCount;
    }

    public function resetTransactionCounter(): void
    {
        $this->txCount = 0;
    }

    /** Xác minh toàn vẹn chuỗi băm SHA-256 của toàn bộ bảng audit_entries. */
    public function verifyChain(): bool
    {
        $expectedPrev = self::GENESIS_HASH;
        $rows = DB::table('audit_entries')->orderBy('seq')->get();

        foreach ($rows as $row) {
            if ($row->prev_hash !== $expectedPrev) {
                return false;
            }

            $payload = [
                'module' => $row->module,
                'action' => $row->action,
                'category' => $row->category,
                'actor_name' => $row->actor_name,
                'subject_type' => $row->subject_type,
                'subject_id' => $row->subject_id,
                'subject_label' => $row->subject_label,
                'business_date' => $row->business_date,
                'after_close' => (bool) $row->after_close,
                'reason' => $row->reason,
                'changes' => json_decode((string) $row->changes, true) ?? [],
                'context' => json_decode((string) $row->context, true) ?? [],
                'occurred_at' => substr((string) $row->occurred_at, 0, 19),
            ];

            if (self::computeHash($row->prev_hash, $payload) !== $row->entry_hash) {
                return false;
            }

            $expectedPrev = $row->entry_hash;
        }

        return true;
    }

    /** @param array<string, mixed> $payload */
    public static function computeHash(string $prevHash, array $payload): string
    {
        return hash('sha256', $prevHash.'|'.json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
