<?php

namespace App\Modules\SharedKernel\Domain\Value;

use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;
use Stringable;

final readonly class Reason implements Stringable
{
    public string $value;

    public function __construct(string $raw)
    {
        $trimmed = trim($raw);
        $len = mb_strlen($trimmed);

        if ($len < 3 || $len > 500) {
            throw new DomainException(SharedError::InvalidReason, 'Lý do phải từ 3 đến 500 ký tự.');
        }

        if (preg_match('/(?<!\d)(?:\+?84|0)\d{9,10}(?!\d)/', $trimmed) || preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $trimmed)) {
            throw new DomainException(SharedError::PersonalDataNotAllowed, 'Lý do không được chứa số điện thoại hoặc email.');
        }

        $this->value = $trimmed;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
