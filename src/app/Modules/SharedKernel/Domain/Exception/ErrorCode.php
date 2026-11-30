<?php

namespace App\Modules\SharedKernel\Domain\Exception;

interface ErrorCode
{
    public function value(): string;
}
