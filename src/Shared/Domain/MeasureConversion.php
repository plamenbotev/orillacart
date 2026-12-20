<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/**
 * The one rule for a measure (a weight, a side) put in other units (PLAN 1167): the exact product of the decimal
 * and the factor, rounded half away from zero to four decimals. The catalog converts its measures in SQL
 * (MeasureSql::scaled()), whose DECIMAL arithmetic is exact and rounds so; this computes the same here, from the
 * same text of the factor (factor()). Multiplying floats instead, as both once did, rounded 1.2345 mm × 0.1 to
 * 0.1235 cm here and to 0.1234 cm in MySQL.
 */
final class MeasureConversion
{
    public const int DECIMALS = 4;
    /** The decimals of a factor's text: as many as the SQL's DECIMAL(40, 20) holds. */
    public const int FACTOR_DECIMALS = 20;

    /**
     * The factor as the exact decimal both sides multiply by: the shortest text that reads back as the same number,
     * to at most FACTOR_DECIMALS decimals.
     */
    public static function factor(float $factor): string
    {
        if (!is_finite($factor) || $factor <= 0) {
            throw new \InvalidArgumentException('A unit factor is a positive number.');
        }
        for ($decimals = 0; $decimals < self::FACTOR_DECIMALS; ++$decimals) {
            $text = number_format($factor, $decimals, '.', '');
            if ((float) $text === $factor) {
                return $text;
            }
        }
        $text = number_format($factor, self::FACTOR_DECIMALS, '.', '');

        return rtrim(rtrim($text, '0'), '.');
    }

    /** The measure in other units, to four decimals; none stays none. */
    public static function scaled(?string $value, float $factor): ?string
    {
        if ($value === null) {
            return null;
        }
        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', $value, $parts) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a measure.', $value));
        }
        $by = explode('.', self::factor($factor));
        $fraction = ($parts[3] ?? '') . ($by[1] ?? '');
        $digits = self::times($parts[2] . ($parts[3] ?? ''), $by[0] . ($by[1] ?? ''));
        $cut = \strlen($fraction) - self::DECIMALS;
        if ($cut > 0) {
            $digits = str_pad($digits, $cut + 1, '0', \STR_PAD_LEFT);
            $up = (int) $digits[\strlen($digits) - $cut] >= 5;
            $digits = substr($digits, 0, -$cut);
            $digits = $up ? self::plusOne($digits) : $digits;
        } else {
            $digits .= str_repeat('0', -$cut);
        }
        $digits = str_pad($digits, self::DECIMALS + 1, '0', \STR_PAD_LEFT);
        $whole = ltrim(substr($digits, 0, -self::DECIMALS), '0');
        $result = ($whole === '' ? '0' : $whole) . '.' . substr($digits, -self::DECIMALS);

        return $parts[1] === '-' && trim($result, '0.') !== '' ? '-' . $result : $result;
    }

    /** The product of two whole numbers written in digits, exactly. */
    private static function times(string $a, string $b): string
    {
        $sum = array_fill(0, \strlen($a) + \strlen($b), 0);
        $left = array_reverse(str_split($a));
        $right = array_reverse(str_split($b));
        foreach ($left as $i => $x) {
            foreach ($right as $j => $y) {
                $sum[$i + $j] += (int) $x * (int) $y;
            }
        }
        $carry = 0;
        foreach ($sum as $k => $digit) {
            $digit += $carry;
            $sum[$k] = $digit % 10;
            $carry = intdiv($digit, 10);
        }
        $digits = ltrim(implode('', array_reverse($sum)), '0');

        return $digits === '' ? '0' : $digits;
    }

    private static function plusOne(string $digits): string
    {
        for ($k = \strlen($digits) - 1; $k >= 0; --$k) {
            if ($digits[$k] !== '9') {
                return substr($digits, 0, $k) . ((int) $digits[$k] + 1) . str_repeat('0', \strlen($digits) - $k - 1);
            }
        }

        return '1' . str_repeat('0', \strlen($digits));
    }
}
