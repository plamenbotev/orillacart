<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Settings\Application\Dto\UpdateSettings;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1141: an empty list of countries to sell to meant every country, so a list emptied by mistake (a filter, an
 * import) opened checkout to the world. Every country is the countries left out; an empty list is refused.
 */
final class SellEverywhereTest extends TestCase
{
    public function testAnEmptyListOfCountriesIsRefused(): void
    {
        $shop = new TestShop();
        $shop->settingsService->sellTo(['BG']);

        foreach ([static fn() => $shop->settingsService->sellTo([]), static fn() => $shop->settingsService->update(new UpdateSettings('EUR', null, 'kg', 'cm', null, null, sellTo: []))] as $empty) {
            try {
                $empty();
                self::fail('an empty list of countries');
            } catch (RuleViolation $e) {
                self::assertSame('orillacart_invalid_sell_to', $e->errorCode);
            }
        }
        self::assertSame(['BG'], $shop->settingsService->current()->sellTo, 'as it was');
    }

    public function testTheCountriesLeftOutAreEveryCountry(): void
    {
        $shop = new TestShop();
        $shop->settingsService->sellTo(['BG']);

        $shop->settingsService->sellTo(null);

        self::assertNull($shop->settingsService->current()->sellTo, 'everywhere reads back as it is sent');
    }

    public function testChangingAnotherSettingKeepsSellingEverywhere(): void
    {
        $shop = new TestShop();

        $shop->settingsService->consumerRules(14, true);

        self::assertNull($shop->settingsService->current()->sellTo);
    }
}
