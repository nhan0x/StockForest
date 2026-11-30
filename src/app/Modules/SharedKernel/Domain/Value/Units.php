<?php

namespace App\Modules\SharedKernel\Domain\Value;

use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;

final readonly class Units
{
    public const MIN = 1;

    public const MAX = 1_000_000;

    public function __construct(public int $value)
    {
        if ($value < self::MIN || $value > self::MAX) {
            throw new DomainException(
                SharedError::ValidationFailed,
                sprintf('Số lượng phải nằm trong khoảng %d đến %d.', self::MIN, self::MAX)
            );
        }
    }
}
