<?php

namespace App\Modules\SharedKernel\Application\Port;

interface UnitOfWork
{
    public function run(callable $work): mixed;

    public function afterCommit(callable $callback): void;
}
