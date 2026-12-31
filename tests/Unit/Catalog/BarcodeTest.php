<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Domain\Barcode;
use PHPUnit\Framework\TestCase;

final class BarcodeTest extends TestCase
{
    public function testItsLastDigitFitsTheOthers(): void
    {
        foreach (['4006381333931', '96385074', '036000291452', '10012345678902', '9780306406157'] as $real) {
            self::assertTrue(Barcode::isOne($real), $real);
        }
        // One digit wrong, two swapped, a length that is none, no digits, and a line break after it.
        foreach (['4006381333932', '4060381333931', '400638133393', '123456789', '', 'abcdefgh', "4006381333931\n", ' 96385074'] as $not) {
            self::assertFalse(Barcode::isOne($not), $not);
        }
    }
}
