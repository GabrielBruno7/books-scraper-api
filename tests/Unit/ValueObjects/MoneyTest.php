<?php

namespace Tests\Unit\ValueObjects;

use App\ValueObjects\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    #[DataProvider('decimalAmounts')]
    public function test_it_converts_a_decimal_amount_to_cents(string $amount, int $expectedCents): void
    {
        $this->assertSame($expectedCents, Money::fromDecimal($amount)->cents);
    }

    public static function decimalAmounts(): array
    {
        return [
            'two decimal places' => ['51.77', 5177],
            'one decimal place' => ['10.5', 1050],
            'no decimal places' => ['10', 1000],
            'zero' => ['0.00', 0],
            'value that floats round badly' => ['0.29', 29],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_it_rejects_an_invalid_decimal_amount(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromDecimal($amount);
    }

    public static function invalidAmounts(): array
    {
        return [
            'three decimal places' => ['10.555'],
            'negative' => ['-1.00'],
            'comma separator' => ['10,50'],
            'currency symbol' => ['£10.50'],
            'empty' => [''],
        ];
    }

    public function test_it_formats_cents_as_a_decimal_string(): void
    {
        $this->assertSame('51.77', Money::fromCents(5177)->toDecimal());
        $this->assertSame('0.05', Money::fromCents(5)->toDecimal());
        $this->assertSame('10.00', Money::fromCents(1000)->toDecimal());
    }

    public function test_it_rejects_negative_cents(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromCents(-1);
    }

    public function test_it_compares_by_value(): void
    {
        $this->assertTrue(Money::fromDecimal('51.77')->equals(Money::fromCents(5177)));
        $this->assertFalse(Money::fromDecimal('51.77')->equals(Money::fromCents(5178)));
    }
}
