<?php

namespace App\Modules\SharedKernel\Application\Port;

interface HealthCheck
{
    public function name(): string;

    public function run(): HealthResult;
}
