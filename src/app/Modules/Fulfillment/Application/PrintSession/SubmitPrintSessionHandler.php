<?php

namespace App\Modules\Fulfillment\Application\PrintSession;

use App\Modules\Fulfillment\Infrastructure\Persistence\Day\BusinessDayRecord;
use App\Modules\Fulfillment\Infrastructure\Persistence\PrintSession\PrintSessionRecord;
use App\Modules\Fulfillment\Infrastructure\Persistence\PrintSession\SessionLineRecord;
use App\Modules\SharedKernel\Application\Port\AuditChange;
use App\Modules\SharedKernel\Application\Port\AuditRecord;
use App\Modules\SharedKernel\Application\Port\AuditRecorder;
use App\Modules\SharedKernel\Application\Port\CacheStore;
use App\Modules\SharedKernel\Application\Port\Clock;
use App\Modules\SharedKernel\Application\Port\UnitOfWork;
use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;
use App\Modules\SharedKernel\Domain\Value\ProductKey;
use App\Modules\SharedKernel\Domain\Value\SalesChannel;
use App\Modules\SharedKernel\Domain\Value\Units;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class SubmitPrintSessionHandler
{
    public const CACHE_NS = 'fulfillment_sessions';

    public function __construct(
        private readonly Clock $clock,
        private readonly AuditRecorder $audit,
        private readonly CacheStore $cache,
        private readonly UnitOfWork $uow,
    ) {}

    /** @return array{id: string, code: string, session_number: int, total_units: int, next_session_number: int} */
    public function __invoke(SubmitPrintSessionCommand $command): array
    {
        $mergedLines = $this->normalizeAndMergeLines($command->lines);

        if ($mergedLines === []) {
            throw new DomainException(SharedError::ValidationFailed, 'Phiên chưa có sản phẩm nào hợp lệ để nộp.');
        }

        // Tuần tự hoá cấp số thứ tự phiên trong ngày bằng row lock trên bảng ngày.
        BusinessDayRecord::query()->firstOrCreate(
            ['business_date' => $command->businessDate->value],
            ['status' => 'open']
        );
        BusinessDayRecord::query()
            ->where('business_date', $command->businessDate->value)
            ->lockForUpdate()
            ->first();

        $maxNumber = (int) PrintSessionRecord::query()
            ->where('business_date', $command->businessDate->value)
            ->max('session_number');

        $sessionNumber = $maxNumber + 1;
        $code = $command->businessDate->shortCode().'-P'.$sessionNumber;
        $totalUnits = array_sum(array_map(static fn (array $l): int => $l['units'], $mergedLines));
        $id = (string) Str::ulid();

        $session = PrintSessionRecord::create([
            'id' => $id,
            'business_date' => $command->businessDate->value,
            'session_number' => $sessionNumber,
            'code' => $code,
            'status' => 'submitted',
            'source' => $command->source,
            'total_orders' => max(0, $command->totalOrders),
            'total_units' => $totalUnits,
            'submitted_by' => $command->actorName,
            'submitted_at' => $this->clock->now()->toUtcString(),
        ]);

        foreach ($mergedLines as $line) {
            SessionLineRecord::create([
                'session_id' => $session->id,
                'channel' => $line['channel'],
                'product_key' => $line['product_key'],
                'units' => $line['units'],
                'slip_code' => $line['slip_code'],
            ]);
        }

        $cache = $this->cache;
        $this->uow->afterCommit(static fn () => $cache->invalidateNamespace(self::CACHE_NS));

        $this->audit->record(new AuditRecord(
            module: 'fulfillment',
            action: 'submit_print_session',
            subjectType: 'print_session',
            subjectId: $session->id,
            subjectLabel: "Phiên {$sessionNumber} · {$code}",
            changes: [
                new AuditChange('status', 'open', 'submitted'),
                new AuditChange('total_units', '0', (string) $totalUnits),
            ],
            reason: $command->reason,
            businessDate: $command->businessDate,
            afterClose: $command->afterClose,
            context: ['code' => $code, 'session_number' => $sessionNumber, 'line_count' => count($mergedLines)],
            actorName: $command->actorName,
        ));

        return [
            'id' => $session->id,
            'code' => $code,
            'session_number' => $sessionNumber,
            'total_units' => $totalUnits,
            'next_session_number' => $sessionNumber + 1,
        ];
    }

    /**
     * Chuẩn hoá và gộp các dòng trùng (channel, product_key) để tránh lỗi UNIQUE khi nhiều phiếu cùng sản phẩm.
     *
     * @param  list<array{channel: string, product_key: string, units: int, slip_code?: ?string}>  $rawLines
     * @return list<array{channel: string, product_key: string, units: int, slip_code: ?string}>
     */
    private function normalizeAndMergeLines(array $rawLines): array
    {
        $merged = [];

        foreach ($rawLines as $raw) {
            $rawUnits = (int) ($raw['units'] ?? 0);
            if ($rawUnits === 0) {
                continue;
            }

            $units = new Units($rawUnits);

            $channel = SalesChannel::tryFrom((string) ($raw['channel'] ?? ''));
            if ($channel === null) {
                throw new DomainException(SharedError::ValidationFailed, 'Kênh bán không hợp lệ.');
            }

            try {
                $productKey = new ProductKey(trim((string) ($raw['product_key'] ?? '')));
            } catch (InvalidArgumentException $e) {
                throw new DomainException(SharedError::ValidationFailed, $e->getMessage());
            }

            $key = "{$channel->value}|{$productKey->value}";
            $slipCode = isset($raw['slip_code']) ? trim((string) $raw['slip_code']) : null;
            $slipCode = $slipCode === '' ? null : $slipCode;

            if (! isset($merged[$key])) {
                $merged[$key] = [
                    'channel' => $channel->value,
                    'product_key' => $productKey->value,
                    'units' => $units->value,
                    'slips' => $slipCode !== null ? [$slipCode] : [],
                ];
            } else {
                $combined = new Units($merged[$key]['units'] + $units->value);
                $merged[$key]['units'] = $combined->value;
                if ($slipCode !== null && ! in_array($slipCode, $merged[$key]['slips'], true)) {
                    $merged[$key]['slips'][] = $slipCode;
                }
            }
        }

        return array_values(array_map(static function (array $row): array {
            $joinedSlips = $row['slips'] === [] ? null : mb_substr(implode(',', $row['slips']), 0, 40);

            return [
                'channel' => $row['channel'],
                'product_key' => $row['product_key'],
                'units' => $row['units'],
                'slip_code' => $joinedSlips,
            ];
        }, $merged));
    }
}
