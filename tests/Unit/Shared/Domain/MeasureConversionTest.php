<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Domain;

use OrillaCart\Extension\Shipping\Units;
use OrillaCart\Shared\Domain\MeasureConversion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A measure in other units is the exact product, rounded half away from zero to four decimals (PLAN 1167): what
 * MySQL's DECIMAL arithmetic gives for the catalog's statements (MeasureConversionInSqlTest holds the two alike).
 */
final class MeasureConversionTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, float, ?string}>
     */
    public static function measures(): iterable
    {
        yield 'none stays none' => [null, 0.1, null];
        yield 'a half rounds up' => ['1.2345', 0.1, '0.1235'];
        yield 'the smallest half' => ['0.0005', 0.1, '0.0001'];
        yield 'below a half' => ['0.0004', 0.1, '0.0000'];
        yield 'a half below zero rounds away from it' => ['-1.2345', 0.1, '-0.1235'];
        yield 'nothing below zero is zero' => ['-0.0004', 0.1, '0.0000'];
        yield 'rounding carries' => ['0.9999', 0.1, '0.1000'];
        yield 'kilograms to grams' => ['1.2', 1000.0, '1200.0000'];
        yield 'inches to centimetres' => ['1', 2.54, '2.5400'];
        yield 'kilograms to pounds' => ['1.0000', Units::weightFactor('kg', 'lb'), '2.2046'];
        yield 'millimetres to metres' => ['1234.5678', Units::lengthFactor('mm', 'm'), '1.2346'];
        yield 'a whole number' => ['7', 1.0, '7.0000'];
    }

    #[DataProvider('measures')]
    public function testAMeasureIsTheExactProductRoundedHalfAwayFromZero(?string $value, float $factor, ?string $expected): void
    {
        self::assertSame($expected, MeasureConversion::scaled($value, $factor));
    }

    public function testAFactorIsTheShortestDecimalThatReadsBackAsIt(): void
    {
        self::assertSame('0.1', MeasureConversion::factor(0.1));
        self::assertSame('1000', MeasureConversion::factor(1000.0));
        self::assertSame('0.39370078740157477', MeasureConversion::factor(Units::lengthFactor('cm', 'in')));
        foreach ([[Units::WEIGHT, Units::weightFactor(...)], [Units::LENGTH, Units::lengthFactor(...)]] as [$units, $of]) {
            foreach (array_keys($units) as $from) {
                foreach (array_keys($units) as $to) {
                    $factor = $of($from, $to);
                    self::assertSame($factor, (float) MeasureConversion::factor($factor), "{$from} to {$to}: the same number");
                }
            }
        }
    }

    public function testAFactorIsPositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        MeasureConversion::factor(0.0);
    }
}
