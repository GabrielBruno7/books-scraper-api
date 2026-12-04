<?php

namespace App\ValueObjects;

use InvalidArgumentException;

final readonly class Money
{
    private const DECIMAL_PATTERN = '/^(?<units>\d+)(?:\.(?<fraction>\d{1,2}))?$/';

    private function __construct(public int $cents)
    {
        if ($cents < 0) {
            throw new InvalidArgumentException('Money cannot be negative.');
        }
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    public static function fromDecimal(string $amount): self
    {
        if (! preg_match(self::DECIMAL_PATTERN, $amount, $parts)) {
            throw new InvalidArgumentException("Invalid money amount [{$amount}].");
        }

        $units = (int) $parts['units'];
        $fraction = (int) str_pad($parts['fraction'] ?? '', 2, '0');

        return new self($units * 100 + $fraction);
    }

    public function toDecimal(): string
    {
        return sprintf('%d.%02d', intdiv($this->cents, 100), $this->cents % 100);
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }
}
