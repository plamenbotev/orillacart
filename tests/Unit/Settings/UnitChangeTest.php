<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Settings\Application\Dto\ShopLocation;
use OrillaCart\Settings\Domain\SettingsChanged;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1136: changing the weight unit saved the new unit first, outside any transaction, then converted the
 * products and the carriers. A failure in a later step left the unit changed, and asking again found nothing
 * changed and converted nothing. The unit is saved last, in the transaction of the conversions (that the
 * conversions roll back with it is UnitChangeTest in the integration tests).
 */
final class UnitChangeTest extends TestCase
{
    private bool $fails = true;

    public function testAFailedConversionLeavesTheUnitAsItWasAndAskingAgainChangesIt(): void
    {
        $shop = new TestShop();
        $shop->content->add(10, 'Lamp');
        $shop->products->save(10, new SaveProduct('10', weight: '1.2'));
        $before = $shop->settingsService->current();
        self::assertSame('kg', $before->weightUnit);
        // Stands in for any step after the products that fails: the carriers' conversion, a lost connection.
        $shop->events->addListener(SettingsChanged::class, function (): void {
            if ($this->fails) {
                throw new \RuntimeException('carriers could not be converted');
            }
        });
        $location = new ShopLocation($before->shopCountry ?? 'BG', $before->shopState, $before->shopPostcode, $before->currency, $before->currencySign, $before->currencyPosition, 'g', $before->dimensionUnit);
        $outermost = $shop->transactions->outermost;

        try {
            $shop->settingsService->locate($location);
            self::fail('expected the failure');
        } catch (\RuntimeException) {
        }

        self::assertSame('kg', $shop->settingsService->current()->weightUnit, 'refused: the unit as it was');
        self::assertSame(1, $shop->transactions->outermost - $outermost, 'the conversions and the unit in one transaction');

        $this->fails = false;
        $shop->settingsService->locate($location);
        self::assertSame('g', $shop->settingsService->current()->weightUnit, 'asked again, it changes');
    }
}
