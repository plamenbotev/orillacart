<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Extension;

use OrillaCart\Shared\Extension\ClosedFailures;
use OrillaCart\Tests\Fixtures\Extension\ClosedFailuresContract;
use OrillaCart\Tests\Fixtures\Extension\MemoryClosedFailures;
use Symfony\Component\Clock\MockClock;

/** The tests' failures of add-ons the shop cannot do without, to the same contract as the site's (OptionClosedFailuresTest). */
final class MemoryClosedFailuresTest extends ClosedFailuresContract
{
    protected function failures(): ClosedFailures
    {
        return new MemoryClosedFailures($this->clock = new MockClock('2026-12-20 10:00:00 UTC'));
    }
}
