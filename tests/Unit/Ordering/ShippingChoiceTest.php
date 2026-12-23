<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Ordering;

use OrillaCart\Ordering\Domain\ShippingChoice;
use PHPUnit\Framework\TestCase;

final class ShippingChoiceTest extends TestCase
{
    public function testACarrierAndItsRateOfOneNameAreSaidOnce(): void
    {
        self::assertSame('Courier – Europe', ShippingChoice::named('Courier', 'Europe'));
        self::assertSame('Ground shipping', ShippingChoice::named('Ground shipping', 'Ground shipping'));
        self::assertSame('Ground shipping', new ShippingChoice('rate:1', 'Bodenversand', 'Bodenversand', shopCarrier: 'Ground shipping', shopRate: 'Ground shipping')->shopName());
        self::assertNull(new ShippingChoice('rate:1', 'Ground shipping', 'Ground shipping')->shopName());
    }
}
