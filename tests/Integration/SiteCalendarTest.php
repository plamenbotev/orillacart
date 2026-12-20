<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Tests\Fixtures\Settings\ShopCalendarContract;

/** The site's calendar, as Settings → General sets its zone, to the same contract as the tests' (SofiaCalendarTest). */
final class SiteCalendarTest extends ShopCalendarContract
{
    /** @var array{mixed, mixed}|null the site's zone settings before the test */
    private ?array $before = null;

    protected function tearDown(): void
    {
        if ($this->before !== null) {
            update_option('timezone_string', $this->before[0]);
            update_option('gmt_offset', $this->before[1]);
        }
    }

    protected function calendarInSofia(): ShopCalendar
    {
        $this->before = [get_option('timezone_string'), get_option('gmt_offset')];
        update_option('timezone_string', 'Europe/Sofia');

        return SiteWiring::get(ShopCalendar::class);
    }
}
