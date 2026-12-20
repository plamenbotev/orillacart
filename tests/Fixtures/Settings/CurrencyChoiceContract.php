<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Application\CurrencyChoice;
use PHPUnit\Framework\TestCase;

/**
 * What the shopper's currency choice does, the site's and the tests' alike (PLAN 1160): none until one is chosen; a
 * currency's code chosen is the choice for the rest of the request; what is no code (in small letters, of another
 * length, with other characters) is not taken, and the choice before it stays.
 */
abstract class CurrencyChoiceContract extends TestCase
{
    /** The choice of a shopper who chose none. */
    abstract protected function choice(): CurrencyChoice;

    public function testNoneUntilOneIsChosenThenThatOne(): void
    {
        $choice = $this->choice();
        self::assertNull($choice->chosen());

        $choice->choose('CHF');
        self::assertSame('CHF', $choice->chosen());
        $choice->choose('EUR');
        self::assertSame('EUR', $choice->chosen(), 'the latest');
    }

    public function testWhatIsNoCurrencysCodeIsNotTaken(): void
    {
        $choice = $this->choice();
        foreach (['eur', 'EURO', 'EU', '', 'E1R', "EUR\n", '<b>'] as $no) {
            $choice->choose($no);
            self::assertNull($choice->chosen(), var_export($no, true) . ' is no code');
        }
        $choice->choose('USD');
        $choice->choose('usd');
        self::assertSame('USD', $choice->chosen(), 'the choice before stays');
    }
}
