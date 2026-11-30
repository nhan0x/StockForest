<?php

namespace App\Modules\Ledger\Infrastructure\Contract;

use App\Modules\Ledger\Contracts\LedgerPosting;
use App\Modules\Ledger\Contracts\PostingLine;
use App\Modules\Ledger\Infrastructure\Persistence\Entry\LedgerEntryRecord;
use App\Modules\SharedKernel\Application\Port\BusinessDayLock;
use App\Modules\SharedKernel\Application\Port\CacheStore;
use App\Modules\SharedKernel\Application\Port\Clock;
use App\Modules\SharedKernel\Application\Port\UnitOfWork;
use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;
use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Value\ProductKey;
use App\Modules\SharedKernel\Domain\Value\Reason;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/**
 * Đường ghi duy nhất vào sổ kho (CONTRACT D-03 & ADR-0004):
 * Luôn kiểm tra BusinessDayLock::admit, chống ghi trùng qua UNIQUE(source_key), và vô hiệu hoá Redis cache tồn kho sau commit.
 */
final class LedgerWriter implements LedgerPosting
{
    public const CACHE_NS = 'ledger';

    public function __construct(
        private readonly BusinessDayLock $dayLock,
        private readonly Clock $clock,
        private readonly CacheStore $cache,
        private readonly UnitOfWork $uow,
    ) {}

    /** @param list<PostingLine> $lines */
    public function post(
        BusinessDate $businessDate,
        string $sourceType,
        string $sourceId,
        array $lines,
        string $actorName,
        bool $mayWriteAfterClose = false,
        ?Reason $reason = null,
    ): int {
        $admission = $this->dayLock->admit($businessDate, $mayWriteAfterClose, $reason);
        $now = $this->clock->now()->toUtcString();
        $count = 0;

        foreach ($lines as $line) {
            if ($line->signedUnits === 0) {
                continue;
            }

            $productKey = (new ProductKey($line->productKey))->value;
            $sourceKey = "{$sourceType}:{$sourceId}:{$productKey}:{$line->entryType}";

            try {
                LedgerEntryRecord::create([
                    'code' => 'SK-'.Str::upper(Str::ulid()->toBase32()),
                    'business_date' => $businessDate->value,
                    'product_key' => $productKey,
                    'signed_units' => $line->signedUnits,
                    'entry_type' => $line->entryType,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'source_key' => $sourceKey,
                    'is_history' => false,
                    'after_close' => $admission->afterClose,
                    'reason' => $admission->reason?->value,
                    'actor_name' => $actorName,
                    'effective_at' => $now,
                ]);
                $count++;
            } catch (QueryException $e) {
                if (! self::isUniqueViolation($e)) {
                    throw $e;
                }

                throw new DomainException(
                    SharedError::DuplicateSource,
                    "Nguồn [{$sourceKey}] đã được ghi vào sổ kho trước đó.",
                    ['source_key' => $sourceKey]
                );
            }
        }

        if ($count > 0) {
            $cache = $this->cache;
            $this->uow->afterCommit(static fn () => $cache->invalidateNamespace(self::CACHE_NS));
        }

        return $count;
    }

    private static function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());

        return in_array($sqlState, ['23505', '23000'], true)
            && str_contains(strtolower($e->getMessage()), 'unique');
    }
}
