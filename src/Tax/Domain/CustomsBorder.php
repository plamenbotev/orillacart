<?php

declare(strict_types=1);

namespace OrillaCart\Tax\Domain;

/**
 * Whether goods sent between two places cross a customs border, where import VAT and duties may be due: not inside a
 * country, nor inside the EU, which for goods takes in Northern Ireland, nor between countries that share their
 * customs with a neighbour.
 */
final class CustomsBorder
{
    /** Countries inside another's customs territory, by the one whose customs they go by. */
    private const array WITHIN = ['LI' => 'CH', 'MC' => 'FR', 'IM' => 'GB', 'PR' => 'US'];

    /**
     * @param bool $fromEu the place is in the EU, Northern Ireland for goods too
     * @param bool $toEu   the same of the other
     */
    public static function between(string $from, bool $fromEu, string $to, bool $toEu): bool
    {
        // Monaco goes by France's customs, so by the EU's.
        $union = static fn(string $country, bool $inEu): bool => $inEu || $country === 'MC';

        return (self::WITHIN[$from] ?? $from) !== (self::WITHIN[$to] ?? $to) && !($union($from, $fromEu) && $union($to, $toEu));
    }
}
