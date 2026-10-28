<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_it_parses_and_formats_without_floats(): void
    {
        $money = Money::of('45000.50');

        $this->assertSame(4500050, $money->minor);
        $this->assertSame('45000.50', $money->toDecimal());
        $this->assertSame('90001.00', $money->times(2)->toDecimal());
        $this->assertSame('1.350.000 ₫', Money::of('1350000.00')->format());
    }

    public function test_arithmetic_and_comparison(): void
    {
        $a = Money::of('100000');
        $b = Money::of('35000.25');

        $this->assertSame('64999.75', $a->minus($b)->toDecimal());
        $this->assertTrue($a->greaterThan($b));
        $this->assertTrue($b->minus($a)->isNegative());
        $this->assertTrue(Money::of('10.10')->equals(Money::of('10.1')));
    }

    public function test_it_rejects_invalid_amounts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of('12.345');
    }

    public function test_it_rejects_currency_mismatch(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of('1', 'VND')->plus(Money::of('1', 'USD'));
    }
}
