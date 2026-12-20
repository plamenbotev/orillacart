<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\Doctrine;

use OrillaCart\Shared\Domain\MeasureConversion;

/**
 * MeasureConversion's rule written in SQL, for statements that convert many rows at once (PLAN 1167): the column
 * times the factor's text read as an exact DECIMAL, rounded to four decimals. MySQL's DECIMAL arithmetic is exact
 * and its ROUND() of one rounds half away from zero, as MeasureConversion::scaled() does; a factor bound as a
 * number was multiplied as a DOUBLE, whose ROUND() rounded the halves down. Bind the parameter to
 * MeasureConversion::factor().
 */
final class MeasureSql
{
    public static function scaled(string $column, string $parameter): string
    {
        return \sprintf('ROUND(%1$s * CAST(:%2$s AS DECIMAL(40, %3$d)), %4$d)', $column, $parameter, MeasureConversion::FACTOR_DECIMALS, MeasureConversion::DECIMALS);
    }
}
