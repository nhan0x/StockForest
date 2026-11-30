<?php

namespace App\Modules\SharedKernel\Domain\Time;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class Instant
{
    public const VN_TZ = 'Asia/Ho_Chi_Minh';

    private DateTimeImmutable $utc;

    private function __construct(DateTimeImmutable $utc)
    {
        $this->utc = $utc->setTimezone(new DateTimeZone('UTC'));
    }

    public static function now(): self
    {
        return new self(new DateTimeImmutable('now', new DateTimeZone('UTC')));
    }

    public static function fromUtcString(string $value): self
    {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        if ($dt === false) {
            throw new InvalidArgumentException("Invalid UTC instant: {$value}");
        }

        return new self($dt);
    }

    public function toUtcString(): string
    {
        return $this->utc->format('Y-m-d H:i:s');
    }

    public function toLocal(): DateTimeImmutable
    {
        return $this->utc->setTimezone(new DateTimeZone(self::VN_TZ));
    }

    public function format(string $localFormat): string
    {
        return $this->toLocal()->format($localFormat);
    }

    public function isBefore(self $other): bool
    {
        return $this->utc < $other->utc;
    }

    public function isAfter(self $other): bool
    {
        return $this->utc > $other->utc;
    }

    public function plusMinutes(int $minutes): self
    {
        return new self($this->utc->modify("{$minutes} minutes"));
    }
}
