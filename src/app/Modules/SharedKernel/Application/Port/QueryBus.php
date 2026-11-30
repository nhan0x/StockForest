<?php

namespace App\Modules\SharedKernel\Application\Port;

interface QueryBus
{
    public function ask(Query $query): mixed;
}
