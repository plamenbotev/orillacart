<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Platform;

use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

/**
 * What the shop's clock gives, the site's and the tests' alike (design 79, PLAN 1068): the moment in UTC, where the
 * shop stores and compares times, and never one earlier than the moment before.
 */
abstract class ClockContract extends TestCase
{
    abstract protected function clock(): ClockInterface;

    public function testTheMomentIsInUtcAndNeverGoesBack(): void
    {
        $clock = $this->clock();
        $first = $clock->now();
        $then = $clock->now();

        self::assertSame(0, $first->getOffset(), 'stored and compared in UTC: text without a zone is the shop\'s, never the clock\'s');
        self::assertSame('UTC', $first->getTimezone()->getName(), 'named UTC, not a zone that is at UTC today');
        self::assertGreaterThanOrEqual($first, $then);
    }
}
