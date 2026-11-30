<?php

namespace App\Modules\SharedKernel\Infrastructure\Persistence;

use App\Modules\SharedKernel\Application\Port\UnitOfWork;
use Illuminate\Support\Facades\DB;

final class TransactionalUnitOfWork implements UnitOfWork
{
    public function run(callable $work): mixed
    {
        if (DB::transactionLevel() > 0) {
            return $work();
        }

        return DB::transaction(static fn () => $work(), 3);
    }

    public function afterCommit(callable $callback): void
    {
        DB::afterCommit($callback);
    }
}
