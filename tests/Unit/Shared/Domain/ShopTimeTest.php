<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Domain;

use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

final class ShopTimeTest extends TestCase
{
    public function testTextWithoutAZoneIsTheShopsAndAMomentIsKeptInUtc(): void
    {
        $sofia = new \DateTimeZone('Europe/Sofia');

        self::assertSame('2026-12-24T08:00:00+00:00', ShopTime::moment('2026-12-24 10:00', $sofia)->format(\DATE_ATOM));
        self::assertSame('2026-12-24T10:00:00+00:00', ShopTime::moment('2026-12-24T10:00:00+00:00', $sofia)->format(\DATE_ATOM));
        self::assertSame('2026-12-24T00:00:00+02:00', ShopTime::day('2026-12-24', $sofia)->format(\DATE_ATOM));
        self::assertSame('2026-12-24T10:00:00+00:00', ShopTime::kept('2026-12-24 10:00')->format(\DATE_ATOM));
    }

    public function testACouponsStartTypedWithoutAZoneIsTheShopsTime(): void
    {
        $shop = new TestShop();

        $coupon = $shop->coupons->create(new SaveCoupon('EVE', 'percent', '10', 'Christmas Eve', startsAt: '2026-12-24 10:00'));

        // The shop is in Sofia: ten in the morning there is eight in UTC, not ten.
        self::assertSame('2026-12-24T08:00:00+00:00', $coupon->startsAt);
    }
}
