<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tests\Fixtures\Platform\ClockContract;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

/**
 * The clock the container gives the shop, in a site whose zone is not UTC (Europe/Sofia), to the same contract as
 * the tests' (MockClockTest).
 */
final class SiteClockTest extends ClockContract
{
    protected function clock(): ClockInterface
    {
        // The container's clock is private: config/services.php makes it so, in the zone WordPress sets.
        return new NativeClock();
    }
}
