<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Application\AmountText;
use OrillaCart\Catalog\Application\TermNames;
use PHPUnit\Framework\TestCase;

/** How names of terms and amounts are written as text and read back (PLAN 1095, 1102). */
final class TermNamesTest extends TestCase
{
    public function testEveryNameComesBackAsItWent(): void
    {
        $names = ['A | B', 'Big > small', 'C:\\Desk', 'ends with \\', '\\|', 'Tables & Chairs', "Rock 'n' roll"];

        self::assertSame($names, TermNames::listed(TermNames::list($names)));
        self::assertSame($names, TermNames::names(TermNames::path($names)));
        $paths = [TermNames::path(['Lighting', 'A | B']), TermNames::path(['x > y'])];
        self::assertSame($paths, TermNames::listedPaths(TermNames::paths($paths)));
        self::assertSame([['Lighting', 'A | B'], ['x > y']], array_map(TermNames::names(...), TermNames::listedPaths(TermNames::paths($paths))));
    }

    public function testCellsWrittenByHandAreReadAsBefore(): void
    {
        self::assertSame(['brass', 'gift'], TermNames::listed('brass | gift'));
        self::assertSame(['brass', 'gift'], TermNames::listed('brass|gift| |'));
        self::assertSame(['Lighting', 'Desk lamps'], TermNames::names('Lighting > Desk lamps'));
        self::assertSame(['C:\\Desk'], TermNames::listed('C:\\Desk'), 'a backslash before anything else is itself');
        self::assertSame([], TermNames::names(' > '));
    }

    public function testAmountsAreReadOnlyInTheWaysTheyAreWritten(): void
    {
        $read = [];
        foreach (['1299', '1299.5', '1.299', '19,90', '1,5', '0,1234', ' 7 ', '1,299', '12,345', '1.299,00', '1 299', '-1', '1e3', '', ',5', '1,', '1,2,3', '١٢'] as $text) {
            $read[$text] = AmountText::read($text);
        }

        self::assertSame([
            '1299' => '1299', '1299.5' => '1299.5', '1.299' => '1.299', '19,90' => '19.90', '1,5' => '1.5', '0,1234' => '0.1234', ' 7 ' => '7',
            '1,299' => null, '12,345' => null, '1.299,00' => null, '1 299' => null, '-1' => null, '1e3' => null, '' => null, ',5' => null, '1,' => null, '1,2,3' => null, '١٢' => null,
        ], $read);
        self::assertTrue(AmountText::ambiguous('1,299'));
        self::assertTrue(AmountText::ambiguous('1,299,000'));
        self::assertFalse(AmountText::ambiguous('19,90'));
        self::assertFalse(AmountText::ambiguous('1299'));
    }
}
