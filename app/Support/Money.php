<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Immutable money amount held as integer minor units (1/100 of the currency unit)
 * so arithmetic never touches floats. Persisted as decimal(12,2) strings.
 */
final readonly class Money implements JsonSerializable, Stringable
{
    private function __construct(public int $minor, public string $currency) {}

    public static function zero(string $currency = 'VND'): self
    {
        return new self(0, $currency);
    }

    public static function ofMinor(int $minor, string $currency = 'VND'): self
    {
        return new self($minor, $currency);
    }

    /** Parse a decimal string/int such as "45000", "45000.50" or 45000. */
    public static function of(string|int $amount, string $currency = 'VND'): self
    {
        $amount = trim((string) $amount);

        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $amount, $m)) {
            throw new InvalidArgumentException("Invalid money amount [{$amount}].");
        }

        $minor = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return new self($m[1] === '-' ? -$minor : $minor, $currency);
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor + $other->minor, $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor - $other->minor, $this->currency);
    }

    public function times(int $multiplier): self
    {
        return new self($this->minor * $multiplier, $this->currency);
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function isNegative(): bool
    {
        return $this->minor < 0;
    }

    public function greaterThan(self $other): bool
    {
        $this->assertSameCurrency($other);

        return $this->minor > $other->minor;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->minor === $other->minor;
    }

    /** Decimal string for persistence, e.g. "45000.00". */
    public function toDecimal(): string
    {
        $abs = abs($this->minor);

        return ($this->minor < 0 ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Human format. VND has no minor unit in practice: "45.000 ₫". */
    public function format(): string
    {
        if ($this->currency === 'VND') {
            return number_format(intdiv($this->minor, 100), 0, ',', '.').' ₫';
        }

        return number_format($this->minor / 100, 2).' '.$this->currency;
    }

    public function __toString(): string
    {
        return $this->format();
    }

    public function jsonSerialize(): array
    {
        return ['amount' => $this->toDecimal(), 'currency' => $this->currency, 'formatted' => $this->format()];
    }

    private function assertSameCurrency(self $other): void
    {
        if ($other->currency !== $this->currency) {
            throw new InvalidArgumentException('Currency mismatch.');
        }
    }
}
