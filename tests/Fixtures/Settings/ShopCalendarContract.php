<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Application\ShopCalendar;
use PHPUnit\Framework\TestCase;

/**
 * What the shop's calendar answers, the site's and the tests' alike (PLAN 1160): the zone the shop is set in, by its
 * name, so a moment in UTC falls on the shop's day, not the server's.
 */
abstract class ShopCalendarContract extends TestCase
{
    /** The shop's calendar, the shop set in Sofia's time. */
    abstract protected function calendarInSofia(): ShopCalendar;

    public function testTheShopsDaysAreThoseOfItsZone(): void
    {
        $zone = $this->calendarInSofia()->timezone();

        self::assertSame('Europe/Sofia', $zone->getName());
        self::assertSame('2026-12-20', new \DateTimeImmutable('2026-12-19 22:30:00 UTC')->setTimezone($zone)->format('Y-m-d'), 'late at night in UTC is the next day in Sofia');
        self::assertSame('2026-07-01 03:00', new \DateTimeImmutable('2026-07-01 00:00:00 UTC')->setTimezone($zone)->format('Y-m-d H:i'), 'with its summer time');
    }
}
