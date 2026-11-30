<?php

namespace App\Modules\Fulfillment\Application\Day;

use App\Modules\Fulfillment\Infrastructure\Contract\EloquentBusinessDayLock;
use App\Modules\Fulfillment\Infrastructure\Persistence\Day\BusinessDayRecord;
use App\Modules\SharedKernel\Application\Port\AuditChange;
use App\Modules\SharedKernel\Application\Port\AuditRecord;
use App\Modules\SharedKernel\Application\Port\AuditRecorder;
use App\Modules\SharedKernel\Application\Port\Clock;
use App\Modules\SharedKernel\Application\Port\UnitOfWork;

final class CloseBusinessDayHandler
{
    public function __construct(
        private readonly Clock $clock,
        private readonly AuditRecorder $audit,
        private readonly EloquentBusinessDayLock $dayLock,
        private readonly UnitOfWork $uow,
    ) {}

    public function __invoke(CloseBusinessDayCommand $command): void
    {
        BusinessDayRecord::query()->firstOrCreate(
            ['business_date' => $command->businessDate->value],
            ['status' => 'open']
        );

        /** @var BusinessDayRecord $day */
        $day = BusinessDayRecord::query()
            ->where('business_date', $command->businessDate->value)
            ->lockForUpdate()
            ->firstOrFail();

        $oldStatus = $day->status;
        $day->update([
            'status' => 'closed',
            'closed_by' => $command->actorName,
            'closed_at' => $this->clock->now()->toUtcString(),
            'note' => $command->note,
        ]);

        $dayLock = $this->dayLock;
        $date = $command->businessDate;
        $this->uow->afterCommit(static fn () => $dayLock->invalidate($date));

        $this->audit->record(new AuditRecord(
            module: 'fulfillment',
            action: 'close_business_day',
            subjectType: 'business_day',
            subjectId: $command->businessDate->value,
            subjectLabel: "Ngày {$command->businessDate->value}",
            changes: [new AuditChange('status', $oldStatus, 'closed')],
            businessDate: $command->businessDate,
            actorName: $command->actorName,
        ));
    }
}
