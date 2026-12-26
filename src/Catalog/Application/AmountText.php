<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

/**
 * An amount or a measure a person typed or a file has, read in the ways it is known to be written and no other
 * (PLAN 1095): whole (1299), with a decimal point (1299.5, 1.299), or with a decimal comma followed by one, two or
 * four digits (1299,5, 19,90). A comma followed by three digits ("1,299") is refused: it is a thousands separator as
 * often as a decimal one, and guessing turned a price of 1299 into 1.299. Grouped digits ("1.299,00", "1 299") and
 * signs are refused too. What is read is written anew with a point; whether it fits a field (its digits, its
 * decimals) is the field's own rule, checked after.
 */
final class AmountText
{
    /**
     * The amount with a decimal point, or null when it is not written in a known way.
     */
    public static function read(string $text): ?string
    {
        $text = trim($text);
        if (preg_match('/^\d+(\.\d+)?$/D', $text) === 1) {
            return $text;
        }
        if (preg_match('/^(\d+),(\d{1,2}|\d{4})$/D', $text, $match) === 1) {
            return "{$match[1]}.{$match[2]}";
        }

        return null;
    }

    /**
     * Whether the text could be a whole number with a thousands separator as well as a decimal one: "1,299".
     */
    public static function ambiguous(string $text): bool
    {
        return preg_match('/^\d{1,3}(,\d{3})+$/D', trim($text)) === 1;
    }
}
