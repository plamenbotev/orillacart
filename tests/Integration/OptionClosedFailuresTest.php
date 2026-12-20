<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Extensions\OptionClosedFailures;
use OrillaCart\Shared\Extension\ClosedFailures;
use OrillaCart\Tests\Fixtures\Extension\ClosedFailuresContract;
use Symfony\Component\Clock\MockClock;

/** The failures of add-ons the shop cannot do without as the site keeps them, to the same contract as the tests' (MemoryClosedFailuresTest). */
final class OptionClosedFailuresTest extends ClosedFailuresContract
{
    private mixed $before = null;

    protected function setUp(): void
    {
        // The site's own failures are put back after the test.
        $this->before = get_option(OptionClosedFailures::OPTION, null);
        delete_option(OptionClosedFailures::OPTION);
    }

    protected function tearDown(): void
    {
        if ($this->before === null) {
            delete_option(OptionClosedFailures::OPTION);
        } else {
            update_option(OptionClosedFailures::OPTION, $this->before, false);
        }
    }

    protected function failures(): ClosedFailures
    {
        // The site's day, not this one: the failures it keeps are those of its last day.
        return new OptionClosedFailures($this->clock = new MockClock('@' . time()));
    }
}
