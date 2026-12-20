<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Domain\CurrencySettings;
use OrillaCart\Settings\Domain\CurrencySettingsRepository;
use OrillaCart\Settings\Domain\OfferedCurrency;
use OrillaCart\Settings\Domain\PriceRounding;
use OrillaCart\Shared\Domain\Currency;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the currencies a shop offers besides its own does, the site's and the tests' alike (PLAN
 * 1160): none until saved, then each with its rate and rounding, in the order saved, each save replacing the one
 * before.
 */
abstract class CurrencySettingsRepositoryContract extends TestCase
{
    abstract protected function currencies(): CurrencySettingsRepository;

    public function testNoneUntilSaved(): void
    {
        self::assertEquals(new CurrencySettings(), $this->currencies()->load());
    }

    public function testEachCurrencyIsKeptWithItsRateAndRoundingInTheOrderSaved(): void
    {
        $currencies = $this->currencies();
        $chosen = new CurrencySettings([
            new OfferedCurrency(new Currency('USD'), '1.0845', PriceRounding::NinetyNine),
            new OfferedCurrency(new Currency('BGN'), '1.95583'),
            new OfferedCurrency(new Currency('JPY'), '162.5', PriceRounding::Whole),
        ]);
        $currencies->save($chosen);

        self::assertEquals($chosen, $currencies->load(), 'every currency as saved, in its order');

        $currencies->save($chosen->without('BGN'));
        self::assertSame(['USD', 'JPY'], array_map(static fn(OfferedCurrency $offered): string => $offered->currency->code, $currencies->load()->offered), 'the later save replaces the earlier');

        $currencies->save(new CurrencySettings());
        self::assertEquals(new CurrencySettings(), $currencies->load(), 'none offered again');
    }
}
