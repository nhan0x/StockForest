<?php

namespace App\Modules\SharedKernel\Domain\Exception;

use RuntimeException;

class DomainException extends RuntimeException
{
    public function __construct(
        public readonly ErrorCode $errorCode,
        string $message = '',
        public readonly array $context = [],
    ) {
        parent::__construct($message !== '' ? $message : $errorCode->value());
    }
}
