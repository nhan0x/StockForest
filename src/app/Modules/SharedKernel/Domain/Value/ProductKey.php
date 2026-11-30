<?php

namespace App\Modules\SharedKernel\Domain\Value;

use InvalidArgumentException;
use Stringable;

final readonly class ProductKey implements Stringable
{
    public function __construct(public string $value)
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,23}$/', $value)) {
            throw new InvalidArgumentException("Invalid ProductKey: {$value}");
        }
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
