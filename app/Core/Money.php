<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Money — immutable value object for monetary amounts.
 *
 * Amounts are stored as integers in minor currency units (cents, fils, etc.)
 * to avoid float precision issues.
 *
 * Usage:
 *   $price  = Money::of(1500, 'KES');    // KSh 15.00
 *   $total  = $price->add(Money::of(200, 'KES'));
 *   echo $total->format();               // "KSh 17.00"
 *   echo $total->minor();                // 1700
 */
final class Money
{
    /**
     * Currency metadata: [code => [decimals, symbol, rounding]]
     * Authoritative per-country decimals come from country packs;
     * these are safe fallback defaults.
     */
    private const CURRENCIES = [
        'KES' => ['decimals' => 2, 'symbol' => 'KSh', 'factor' => 100],
        'UGX' => ['decimals' => 0, 'symbol' => 'USh', 'factor' => 1],
        'TZS' => ['decimals' => 0, 'symbol' => 'TSh', 'factor' => 1],
        'RWF' => ['decimals' => 0, 'symbol' => 'RF',  'factor' => 1],
        'ETB' => ['decimals' => 2, 'symbol' => 'Br',  'factor' => 100],
        'BIF' => ['decimals' => 0, 'symbol' => 'Fr',  'factor' => 1],
        'SOS' => ['decimals' => 2, 'symbol' => 'Sh',  'factor' => 100],
        'SSP' => ['decimals' => 2, 'symbol' => '£',   'factor' => 100],
        'USD' => ['decimals' => 2, 'symbol' => '$',   'factor' => 100],
        'EUR' => ['decimals' => 2, 'symbol' => '€',   'factor' => 100],
    ];

    private int    $amount;       // in minor units
    private string $currency;

    private function __construct(int $amount, string $currency)
    {
        if (!isset(self::CURRENCIES[$currency])) {
            // Unknown currency — treat as 2-decimal, currency code as symbol
            // Still immutable and safe
        }
        $this->amount   = $amount;
        $this->currency = strtoupper($currency);
    }

    // ── Factory methods ───────────────────────────────────────────────────────

    /**
     * Create from minor units (safe — use this from DB values).
     */
    public static function ofMinor(int $minor, string $currency): self
    {
        return new self($minor, $currency);
    }

    /**
     * Backwards-compatible alias used by tests and older call sites.
     */
    public static function fromMinor(int $minor, string $currency): self
    {
        return self::ofMinor($minor, $currency);
    }

    /**
     * Create from a decimal amount (converts to minor units).
     * Use with caution — prefer ofMinor() from stored values.
     */
    public static function of(float|int|string $amount, string $currency): self
    {
        $meta  = self::CURRENCIES[$currency] ?? ['factor' => 100, 'decimals' => 2];
        $minor = (int) round((float) $amount * $meta['factor']);
        return new self($minor, $currency);
    }

    public static function zero(string $currency): self
    {
        return new self(0, $currency);
    }

    // ── Arithmetic (returns new immutable instance) ───────────────────────────

    public function add(Money $other): self
    {
        $this->assertSameCurrency($other);
        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(Money $other): self
    {
        $this->assertSameCurrency($other);
        $result = $this->amount - $other->amount;
        if ($result < 0) {
            throw new \InvalidArgumentException('Cannot subtract more than the available balance.');
        }
        return new self($result, $this->currency);
    }

    public function multiply(float|int $factor): self
    {
        return new self((int) round($this->amount * $factor), $this->currency);
    }

    public function divide(float|int $divisor): self
    {
        if ($divisor == 0) {
            throw new \DivisionByZeroError('Cannot divide Money by zero.');
        }
        return new self((int) round($this->amount / $divisor), $this->currency);
    }

    public function negate(): self
    {
        return new self(-$this->amount, $this->currency);
    }

    public function abs(): self
    {
        return new self(abs($this->amount), $this->currency);
    }

    // ── Percentage helpers ────────────────────────────────────────────────────

    public function percentage(float $pct): self
    {
        return new self((int) round($this->amount * $pct / 100), $this->currency);
    }

    /**
     * Backwards-compatible alias used by tests.
     */
    public function percent(float $pct): self
    {
        return $this->percentage($pct);
    }

    // ── Comparison ────────────────────────────────────────────────────────────

    public function equals(Money $other): bool
    {
        return $this->currency === $other->currency && $this->amount === $other->amount;
    }

    public function greaterThan(Money $other): bool
    {
        $this->assertSameCurrency($other);
        return $this->amount > $other->amount;
    }

    public function lessThan(Money $other): bool
    {
        $this->assertSameCurrency($other);
        return $this->amount < $other->amount;
    }

    public function isZero(): bool { return $this->amount === 0; }
    public function isPositive(): bool { return $this->amount > 0; }
    public function isNegative(): bool { return $this->amount < 0; }

    // ── Accessors ─────────────────────────────────────────────────────────────

    /** Amount in minor units (safe to store in DB). */
    public function minor(): int { return $this->amount; }

    /** Currency code. */
    public function currency(): string { return $this->currency; }

    /** Decimal amount as float (use only for display, never for storage). */
    public function decimal(): float
    {
        $factor = self::CURRENCIES[$this->currency]['factor'] ?? 100;
        return $this->amount / $factor;
    }

    // ── Formatting ────────────────────────────────────────────────────────────

    /**
     * Format for display.
     * Optionally pass a Translator for locale-aware formatting.
     */
    public function format(?Translator $translator = null): string
    {
        $meta     = self::CURRENCIES[$this->currency] ?? ['decimals' => 2, 'symbol' => $this->currency, 'factor' => 100];
        $decimals = $meta['decimals'];
        $symbol   = $meta['symbol'];
        $amount   = $this->decimal();

        if ($translator !== null) {
            return $translator->formatMoney($this->amount, $this->currency, $decimals);
        }

        return $symbol . ' ' . number_format($amount, $decimals, '.', ',');
    }

    public function __toString(): string
    {
        return $this->format();
    }

    // ── Serialisation ─────────────────────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'minor'    => $this->amount,
            'currency' => $this->currency,
            'decimal'  => $this->decimal(),
            'display'  => $this->format(),
        ];
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    private function assertSameCurrency(Money $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new \InvalidArgumentException(
                "Currency mismatch: {$this->currency} vs {$other->currency}. "
                . "Convert currencies explicitly; never mix them."
            );
        }
    }
}
