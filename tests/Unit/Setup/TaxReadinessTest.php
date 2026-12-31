<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Setup;

use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Setup\Application\Check\CountryNames;
use OrillaCart\Setup\Application\Check\TaxReadiness;
use OrillaCart\Setup\Application\Dto\Readiness;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Tax\Application\Dto\SaveImportRegistration;
use OrillaCart\Tax\Application\Dto\SaveImportSchemes;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tax\Application\Dto\SaveTaxRate;
use OrillaCart\Tax\Application\TaxSettingsService;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Geography\InMemoryCountryRepository;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use OrillaCart\Tests\Fixtures\Settings\ChosenCurrency;
use OrillaCart\Tests\Fixtures\Settings\MemoryCurrencySettings;
use OrillaCart\Tests\Fixtures\Tax\InMemoryTaxGroupRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TaxReadinessTest extends TestCase
{
    /**
     * @param list<string> $sellTo
     * @param list<string> $rated
     * @param list<string> $advised
     */
    #[DataProvider('shops')]
    public function testACountrySoldToWithoutARateIsAdvice(string $country, array $sellTo, TaxBasis $basis, array $rated, array $advised, string $named = ''): void
    {
        $shop = new TestShop();
        $shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, $country, sellTo: $sellTo));
        $group = $shop->taxGroups->create(new SaveTaxGroup('Standard'))->id;
        foreach ($rated as $code) {
            $shop->taxGroups->addRate($group, new SaveTaxRate($code, null, '20', 'VAT'));
        }
        $shop->taxSettings->save(new TaxSettings($basis, $group));

        $geography = new GeographyService(new InMemoryCountryRepository());
        $settings = new TaxSettingsService($shop->taxSettings, new InMemoryTaxGroupRepository(), new FixedExtensions(), $shop->settingsService, new Currencies(new MemoryCurrencySettings(), $shop->settingsService, new ChosenCurrency()));
        $found = new TaxReadiness($settings, $shop->taxGroups, $shop->settingsService, $geography, new CountryNames($geography), $shop->importSchemes)->check();

        self::assertSame($advised, array_map(static fn(Readiness $one): string => $one->key, $found));
        self::assertNotContains(true, array_column($found, 'stops'), 'the shop alone knows where it must charge');
        if ($named !== '') {
            self::assertStringContainsString("also sells to {$named}, for which", (string) $found[0]->message);
        }
    }

    public function testOnceRegisteredForImportsThereNothingIsTaxedTwice(): void
    {
        $shop = new TestShop();
        $shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'US'));
        self::assertSame(['DE', 'CA'], $shop->importSchemes->taxedTwice(['US', 'DE', 'CA']));

        $shop->importSchemes->save(new SaveImportSchemes([new SaveImportRegistration('ioss', 'IM2760000001', '150')]));

        self::assertSame(['CA'], $shop->importSchemes->taxedTwice(['US', 'DE', 'CA']));
    }

    /** PLAN 1538: sent straight from abroad, goods are imported in the shop's own country too. */
    public function testGoodsSentFromAbroadAreTaxedTwiceAtHomeToo(): void
    {
        $shop = new TestShop();
        $shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG', goodsFrom: 'JP'));

        self::assertSame(['BG', 'DE'], $shop->importSchemes->taxedTwice(['BG', 'DE', 'JP']));
    }

    /** @return iterable<string, array{0: string, 1: list<string>, 2: TaxBasis, 3: list<string>, 4: list<string>, 5?: string}> */
    public static function shops(): iterable
    {
        yield 'every country it names has a rate' => ['US', ['US', 'DE'], TaxBasis::ShippingAddress, ['US', 'DE'], ['tax.import']];
        yield 'a Bulgarian shop with rates in the EU alone' => ['BG', ['BG', 'DE'], TaxBasis::ShippingAddress, ['BG', 'DE'], []];
        yield 'a US shop that names Germany' => ['US', ['US', 'DE'], TaxBasis::ShippingAddress, ['US'], ['tax.abroad'], 'Germany'];
        yield 'a US shop that sells everywhere owes no tax all over the world' => ['US', [], TaxBasis::ShippingAddress, ['US'], []];
        yield 'a Bulgarian shop: Germany is in the EU, the US an export' => ['BG', ['BG', 'DE', 'US'], TaxBasis::ShippingAddress, ['BG'], ['tax.abroad'], 'Germany'];
        yield 'a Bulgarian shop that sells everywhere' => ['BG', [], TaxBasis::EuDestination, ['BG'], ['tax.abroad']];
        yield 'its own rate for all of the EU' => ['BG', ['BG', 'DE'], TaxBasis::EuOrigin, ['BG'], []];
        yield 'neither at home nor abroad' => ['US', ['US', 'DE'], TaxBasis::BillingAddress, ['GB'], ['tax.home', 'tax.abroad']];
        yield 'a rate for a country it no longer sells to' => ['US', ['US'], TaxBasis::ShippingAddress, ['US', 'DE'], []];
    }
}
