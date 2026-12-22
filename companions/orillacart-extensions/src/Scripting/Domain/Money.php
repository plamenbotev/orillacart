<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/**
 * An amount as scripts have it: a decimal of up to four places, kept as whole ten-thousandths, so sums are exact. The
 * public API has amounts as text ("12.50"), which of() reads and __toString() writes. The language's own (design 84):
 * the shop reckons with a type of its own, and MoneyCases holds both to the same answers.
 */
final readonly class Money implements \Stringable
{
    public const int DECIMALS = 4;
    /** The largest amount, either way: what the shop's tables hold. */
    public const string MAX = '99999999999.9999';

    private const int MOST = 999_999_999_999_999;
    private const int ONE = 10_000;

    private function __construct(public int $tenThousandths)
    {
        if ($tenThousandths > self::MOST || $tenThousandths < -self::MOST) {
            throw self::tooLarge();
        }
    }

    /** @param string $value "20", "8.5", "-1.25"; a line break after it is let go, as in the text of an answer from outside */
    public static function of(string $value): self
    {
        if (preg_match('/^(?<sign>-?)(?<whole>\d{1,11})(\.(?<part>\d{1,4}))?\n?\z/', $value, $read) !== 1) {
            throw new Refusal('"%1$s" is not an amount; use a number up to %2$s with up to %3$d decimals.', 'orillacart_invalid_amount', values: [$value, self::MAX, self::DECIMALS]);
        }

        return new self((int) ($read['sign'] . $read['whole'] . str_pad($read['part'] ?? '', self::DECIMALS, '0')));
    }

    public static function fromTenThousandths(int $tenThousandths): self
    {
        return new self($tenThousandths);
    }

    /** Whether the text is a currency's code: three capital letters and nothing after them. */
    public static function isCurrency(string $code): bool
    {
        return preg_match('/^[A-Z]{3}\z/', $code) === 1;
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function add(self $other): self
    {
        return new self($this->tenThousandths + $other->tenThousandths);
    }

    public function subtract(self $other): self
    {
        return new self($this->tenThousandths - $other->tenThousandths);
    }

    public function times(int $quantity): self
    {
        // Asked of a float first: a product past what a whole number holds would be one.
        return abs((float) $this->tenThousandths * $quantity) > self::MOST ? throw self::tooLarge() : new self($this->tenThousandths * $quantity);
    }

    /** With no more decimals than these, rounded half away from zero: 0.435 with two is 0.44. */
    public function rounded(int $decimals): self
    {
        if ($decimals < 0 || $decimals > self::DECIMALS) {
            throw new \InvalidArgumentException(\sprintf('Amounts round to 0 to %d decimals.', self::DECIMALS));
        }
        $step = 10 ** (self::DECIMALS - $decimals);
        $half = intdiv($step, 2);

        return new self(intdiv($this->tenThousandths + ($this->tenThousandths < 0 ? -$half : $half), $step) * $step);
    }

    public function compare(self $other): int
    {
        return $this->tenThousandths <=> $other->tenThousandths;
    }

    public function equals(self $other): bool
    {
        return $this->compare($other) === 0;
    }

    public function isNegative(): bool
    {
        return $this->tenThousandths < 0;
    }

    public function isZero(): bool
    {
        return $this->tenThousandths === 0;
    }

    /** Rounded, with exactly these decimals: "8.50" with two, "9" with none. */
    public function format(int $decimals): string
    {
        $all = $this->rounded($decimals)->toFixed();

        return rtrim(substr($all, 0, \strlen($all) - self::DECIMALS + $decimals), '.');
    }

    /** With all four decimals: "8.5000". */
    public function toFixed(): string
    {
        $size = abs($this->tenThousandths);

        return ($this->isNegative() ? '-' : '') . intdiv($size, self::ONE) . '.' . str_pad((string) ($size % self::ONE), self::DECIMALS, '0', \STR_PAD_LEFT);
    }

    /** As short as it goes: "8.5", "20". */
    public function __toString(): string
    {
        return rtrim(rtrim($this->toFixed(), '0'), '.');
    }

    private static function tooLarge(): Refusal
    {
        return new Refusal('The amount is larger than %s.', 'orillacart_amount_too_large', values: [self::MAX]);
    }
}
