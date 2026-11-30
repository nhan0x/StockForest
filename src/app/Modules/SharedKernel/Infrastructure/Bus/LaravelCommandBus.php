<?php

namespace App\Modules\SharedKernel\Infrastructure\Bus;

use App\Modules\SharedKernel\Application\Port\AuditRecorder;
use App\Modules\SharedKernel\Application\Port\BusinessDayLock;
use App\Modules\SharedKernel\Application\Port\Command;
use App\Modules\SharedKernel\Application\Port\CommandBus;
use App\Modules\SharedKernel\Application\Port\ConcernsBusinessDate;
use App\Modules\SharedKernel\Application\Port\UnitOfWork;
use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;
use Illuminate\Contracts\Container\Container;
use RuntimeException;

/**
 * Pipeline xử lý Command (CONTRACT.md mục 4.5):
 * Transaction -> BusinessDayLock::admit -> Handler -> AuditCompleteness check -> Commit.
 */
final class LaravelCommandBus implements CommandBus
{
    public function __construct(
        private readonly Container $container,
        private readonly UnitOfWork $uow,
        private readonly BusinessDayLock $dayLock,
        private readonly AuditRecorder $audit,
    ) {}

    public function dispatch(Command $command): mixed
    {
        $handlerClass = preg_replace('/Command$/', 'Handler', $command::class);
        if (! is_string($handlerClass) || ! class_exists($handlerClass)) {
            throw new RuntimeException('Command handler not found for '.$command::class);
        }

        $handler = $this->container->make($handlerClass);

        return $this->uow->run(function () use ($command, $handler) {
            $auditCountBefore = $this->audit->countInCurrentTransaction();

            if ($command instanceof ConcernsBusinessDate) {
                $this->dayLock->admit(
                    $command->businessDate(),
                    $command->mayWriteAfterClose(),
                    $command->afterCloseReason(),
                );
            }

            $result = $handler($command);

            if ($this->audit->countInCurrentTransaction() <= $auditCountBefore) {
                throw new DomainException(
                    SharedError::AuditMissing,
                    'Mutating command ['.$command::class.'] must record at least one audit entry in the same transaction.'
                );
            }

            return $result;
        });
    }
}
