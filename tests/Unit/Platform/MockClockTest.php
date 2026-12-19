<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Platform\ClockContract;
use Psr\Clock\ClockInterface;

/** The tests' clock, as TestShop makes it, to the same contract as the site's (SiteClockTest). */
final class MockClockTest extends ClockContract
{
    protected function clock(): ClockInterface
    {
        return new TestShop()->clock;
    }
}
