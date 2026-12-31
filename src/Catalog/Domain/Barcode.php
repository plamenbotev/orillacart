<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

/**
 * A barcode (GTIN: EAN, UPC or ISBN): 8, 12, 13 or 14 digits, the last of them worked out from the others, so one
 * mistyped is told from one that is.
 */
final class Barcode
{
    /** Its shape, for a schema; empty for none. Whether it is one is isOne()'s to say. */
    public const string PATTERN = '^([0-9]{8}|[0-9]{12,14})?$';
    public const string MESSAGE = '"%s" is not a barcode. A barcode has 8, 12, 13 or 14 digits, and the last one is worked out from the others: look for a digit mistyped.';
    public const string REFUSED = 'orillacart_invalid_barcode';

    public static function isOne(string $digits): bool
    {
        if ($digits === '' || preg_match('/' . self::PATTERN . '/D', $digits) !== 1) {
            return false;
        }
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $at => $digit) {
            $sum += (int) $digit * ($at % 2 === 0 ? 1 : 3);
        }

        return $sum % 10 === 0;
    }

    /**
     * @param string|null $digits null for none
     *
     * @throws CatalogRuleViolation
     */
    public static function check(?string $digits): void
    {
        if ($digits !== null && !self::isOne($digits)) {
            throw new CatalogRuleViolation(self::MESSAGE, self::REFUSED, values: [$digits]);
        }
    }
}
