<?php

namespace App\Modules\SharedKernel\Domain\Time;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stringable;

final readonly class BusinessDate implements Stringable
{
    private function __construct(public string $value)
    {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $value, new DateTimeZone(Instant::VN_TZ));
        if ($dt === false || $dt->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException("Invalid BusinessDate: {$value}");
        }
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public static function fromInstant(Instant $instant): self
    {
        return new self($instant->toLocal()->format('Y-m-d'));
    }

    public function isBefore(self $other): bool
    {
        return $this->value < $other->value;
    }

    public function isAfter(self $other): bool
    {
        return $this->value > $other->value;
    }

    public function addDays(int $days): self
    {
        $dt = new DateTimeImmutable($this->value, new DateTimeZone(Instant::VN_TZ));

        return new self($dt->modify("{$days} days")->format('Y-m-d'));
    }

    public function shortCode(): string
    {
        return substr($this->value, 8, 2).substr($this->value, 5, 2);
    }

    public function monthKey(): string
    {
        return substr($this->value, 0, 7);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
