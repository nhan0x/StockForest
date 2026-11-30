<?php

namespace App\Modules\Fulfillment\Infrastructure\Contract;

use App\Modules\Fulfillment\Infrastructure\Persistence\Day\BusinessDayRecord;
use App\Modules\SharedKernel\Application\Port\BusinessDayLock;
use App\Modules\SharedKernel\Application\Port\CacheStore;
use App\Modules\SharedKernel\Application\Port\WriteAdmission;
use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;
use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Value\Reason;
use Illuminate\Support\Facades\DB;

/**
 * Chủ sở hữu khoá ngày (ADR-0008 & CONTRACT D-03).
 * - Đọc trạng thái (isClosed): dùng Redis cache.
 * - Ghi (admit trong giao dịch): khoá dòng DB (FOR UPDATE) để tuần tự hoá tuyệt đối với CloseBusinessDay.
 */
final class EloquentBusinessDayLock implements BusinessDayLock
{
    public const CACHE_NS = 'fulfillment_day';

    public function __construct(private readonly CacheStore $cache) {}

    public function admit(BusinessDate $day, bool $mayWriteAfterClose = false, ?Reason $afterCloseReason = null): WriteAdmission
    {
        $closed = DB::transactionLevel() > 0
            ? $this->isClosedWithLock($day)
            : $this->isClosed($day);

        if (! $closed) {
            return new WriteAdmission($day, false, $afterCloseReason);
        }

        if (! $mayWriteAfterClose || $afterCloseReason === null) {
            throw new DomainException(
                SharedError::DayClosed,
                "Ngày {$day->value} đã chốt kiểm. Không thể ghi dữ liệu nếu không có quyền ghi sau chốt và lý do hợp lệ."
            );
        }

        return new WriteAdmission($day, true, $afterCloseReason);
    }

    public function isClosed(BusinessDate $day): bool
    {
        return (bool) $this->cache->remember(self::CACHE_NS, "closed:{$day->value}", static function () use ($day): bool {
            $status = BusinessDayRecord::query()
                ->where('business_date', $day->value)
                ->value('status');

            return $status === 'closed';
        });
    }

    public function invalidate(BusinessDate $day): void
    {
        $this->cache->forget(self::CACHE_NS, "closed:{$day->value}");
        $this->cache->invalidateNamespace(self::CACHE_NS);
    }

    private function isClosedWithLock(BusinessDate $day): bool
    {
        BusinessDayRecord::query()->firstOrCreate(
            ['business_date' => $day->value],
            ['status' => 'open']
        );

        $status = BusinessDayRecord::query()
            ->where('business_date', $day->value)
            ->lockForUpdate()
            ->value('status');

        return $status === 'closed';
    }
}
