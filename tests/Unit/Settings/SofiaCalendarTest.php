<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Tests\Fixtures\Invoicing\SofiaCalendar;
use OrillaCart\Tests\Fixtures\Settings\ShopCalendarContract;

/** The tests' calendar, to the same contract as the site's (SiteCalendarTest). */
final class SofiaCalendarTest extends ShopCalendarContract
{
    protected function calendarInSofia(): ShopCalendar
    {
        return new SofiaCalendar();
    }
}
