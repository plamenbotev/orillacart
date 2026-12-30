<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Settings\Domain\CurrencySettings;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\OfferedCurrency;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Tests\Fixtures\Extension\ShopInMemory;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Tests\Fixtures\Settings\ChosenCurrency;
use PHPUnit\Framework\TestCase;

/** The facts of the shop an add-on may ask for (design 84, PLAN 1309). */
final class AddOnShopTest extends TestCase
{
    public function testTheShopSaysItsMoneyAsItPricesAndWritesIt(): void
    {
        $chosen = new ChosenCurrency();
        $shop = ShopInMemory::with(
            new StoreSettings(new Currency('HUF'), 0, WeightUnit::Kilogram, DimensionUnit::Centimetre, currencySign: 'Ft'),
            new CurrencySettings([new OfferedCurrency(new Currency('EUR'), '0.0025')]),
            $chosen,
        );

        self::assertSame(['HUF', 0, 2, 'HUF'], [$shop->currency(), $shop->decimals(), $shop->decimals('EUR'), $shop->shopperCurrency()]);
        self::assertSame(['1,235 Ft', '5.00 EUR'], [$shop->money('1234.5'), $shop->money('5', 'EUR')], 'never converted');
        self::assertSame(StoreSettings::DEFAULT_HISTORY_DAYS, $shop->historyDays());

        $chosen->currency = 'EUR';
        self::assertSame('EUR', $shop->shopperCurrency());
        $chosen->currency = 'USD';
        self::assertSame('HUF', $shop->shopperCurrency(), 'a currency the shop does not offer is not the shopper\'s');
    }

    public function testTheLanguageIsTheContentsWhereItIsTranslatedAndOtherwiseWordPresss(): void
    {
        $content = new FakeContentLanguages();
        $content->current = 'de';

        self::assertSame('de_DE', ShopInMemory::with(content: $content, languages: new FakeLanguages('fr_FR'))->language());
        self::assertSame('fr_FR', ShopInMemory::with(languages: new FakeLanguages('fr_FR'))->language());
    }

    public function testWorkIsDoneInTheLanguageAskedAndNoLonger(): void
    {
        $languages = new FakeLanguages('fr_FR');
        $shop = ShopInMemory::with(languages: $languages);

        self::assertSame('de_DE', $shop->inLanguage('de_DE', static fn(): string => $shop->language()));
        self::assertSame('fr_FR', $shop->language());
        $this->expectException(\InvalidArgumentException::class);
        $shop->inLanguage('../de_DE', static fn(): never => self::fail('The name finds files.'));
    }

    public function testItSaysWhetherTheRequestMayOnlyRead(): void
    {
        self::assertTrue(ShopInMemory::with(readOnly: true)->isReadOnly());
        self::assertFalse(ShopInMemory::with()->isReadOnly());
        self::assertTrue(ShopInMemory::with(byKey: true)->isByKey());
        self::assertFalse(ShopInMemory::with()->isByKey());
    }

    public function testWhatIsNoAmountOrCurrencyIsRefused(): void
    {
        $shop = ShopInMemory::with();
        foreach ([static fn(): mixed => $shop->money('12,50'), static fn(): mixed => $shop->money('5', 'euro'), static fn(): mixed => $shop->decimals("EUR\n")] as $asked) {
            try {
                $asked();
                self::fail('It was answered.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
