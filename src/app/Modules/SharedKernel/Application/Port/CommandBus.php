<?php

namespace App\Modules\SharedKernel\Application\Port;

interface CommandBus
{
    public function dispatch(Command $command): mixed;
}
