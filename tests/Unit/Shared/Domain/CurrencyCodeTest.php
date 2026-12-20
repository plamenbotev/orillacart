<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Domain;

use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\RuleViolation;
use PHPUnit\Framework\TestCase;

/**
 * A currency's code is three capital letters and nothing after them (PLAN 1160): "EUR" with a line break after it
 * passed the check, as `$` in a pattern lets one through, and went on as the shopper's currency from a cookie.
 */
final class CurrencyCodeTest extends TestCase
{
    public function testACodeIsThreeCapitalLettersAndNothingMore(): void
    {
        self::assertTrue(Currency::isCode('EUR'));
        foreach (['eur', 'EURO', 'EU', '', 'E1R', "EUR\n", "EUR\r\n", ' EUR'] as $no) {
            self::assertFalse(Currency::isCode($no), var_export($no, true));
        }
    }

    public function testACurrencyIsMadeOfACodeAlone(): void
    {
        $this->expectException(RuleViolation::class);

        new Currency("EUR\n");
    }
}
