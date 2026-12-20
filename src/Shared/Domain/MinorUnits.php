<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/**
 * Amounts as whole numbers of a currency's smallest unit, as payment and agent APIs count them: 12.34 EUR is 1234,
 * 1500 JPY is 1500. The one owner of the conversion both ways (PLAN 1132). By ISO 4217's minor units unless the API
 * counts otherwise (Stripe counts Icelandic krónur in hundredths), never by the decimals the shop shows: a shop of
 * whole forints still tells an agent 199000 for 1990 Ft, as an agent reads HUF in fillér.
 */
final class MinorUnits
{
    /** The amount in the currency's ISO 4217 minor units, rounded half away from zero to them. */
    public static function of(Money $amount, string $currency): int
    {
        return self::at($amount, new Currency($currency)->decimals());
    }

    /** An amount counted in the currency's ISO 4217 minor units, as a decimal number: 199000 HUF is "1990.00". */
    public static function major(int $minor, string $currency): string
    {
        return self::majorAt($minor, new Currency($currency)->decimals());
    }

    /**
     * The amount in units of 10^-exponent, for an API that counts a currency otherwise than ISO 4217 does.
     *
     * @param int $exponent the decimals the API's unit is of, 0 to 4
     */
    public static function at(Money $amount, int $exponent): int
    {
        return (int) str_replace('.', '', $amount->format($exponent));
    }

    /**
     * An amount counted in units of 10^-exponent, as a decimal number.
     *
     * @param int $exponent the decimals the API's unit is of, 0 to 4
     */
    public static function majorAt(int $minor, int $exponent): string
    {
        if ($exponent === 0) {
            return (string) $minor;
        }
        $digits = str_pad((string) abs($minor), $exponent + 1, '0', \STR_PAD_LEFT);

        return ($minor < 0 ? '-' : '') . substr($digits, 0, -$exponent) . '.' . substr($digits, -$exponent);
    }
}
