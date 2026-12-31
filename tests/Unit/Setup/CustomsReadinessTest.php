<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Setup;

use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Setup\Infrastructure\WordPress\Check\CustomsReadiness;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Geography\InMemoryCountryRepository;
use PHPUnit\Framework\TestCase;

final class CustomsReadinessTest extends TestCase
{
    public function testAShopThatSellsAcrossACustomsBorderHearsHowManyProductsLackDetails(): void
    {
        $shop = new TestShop();
        $shop->content->add(10, 'Lamp');
        $shop->products->save(10, new SaveProduct('30'));
        $check = new CustomsReadiness($shop->settingsService, new GeographyService(new InMemoryCountryRepository()), $shop->importSchemes, $shop->productCustoms);
        $shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre));
        self::assertSame([], $check->check(), 'where the shop is is not known yet');

        $shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG'));
        self::assertSame(['customs.products'], array_column($check->check(), 'key'));

        $shop->products->save(10, new SaveProduct('30', 'virtual'));
        self::assertSame([], $check->check());
    }
}
