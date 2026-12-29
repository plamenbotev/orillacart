<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Setup;

use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Setup\Application\Check\ShippingReadiness;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\TestShipMethod;
use OrillaCart\Tests\Fixtures\Geography\InMemoryCountryRepository;
use PHPUnit\Framework\TestCase;

final class ShippingReadinessTest extends TestCase
{
    public function testACourierCountsWhileCheckoutOffersIt(): void
    {
        $shop = new TestShop(shippingMethods: [$method = new TestShipMethod()]);
        $shop->carriers->create(new SaveCarrier('Courier', method: TestShipMethod::ID, methodSettings: ['account' => 'A-1', 'per_kg' => '2']));
        $check = new ShippingReadiness($shop->carriers, $shop->shippingQuotes, $shop->settingsService, new GeographyService(new InMemoryCountryRepository()));
        self::assertSame([], $check->check());

        $method->broken = true;

        self::assertSame(['shipping.none'], array_column($check->check(), 'key'), 'its add-on is off or not set up');
    }
}
