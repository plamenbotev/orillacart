<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Ordering;

use OrillaCart\Ordering\Domain\OrderSeek;
use PHPUnit\Framework\TestCase;

/**
 * A page of the orders list reads only the page (PLAN 1179): from the order it goes on from, or from the nearer
 * end of the list, so the last of 5 000 pages counts past nothing.
 */
final class OrderSeekTest extends TestCase
{
    public function testAPageByItsNumberIsCountedFromTheNearerEnd(): void
    {
        $plan = static fn(int $page): array => array_intersect_key(OrderSeek::page($page)->plan(100_000, 20), ['backwards' => 0, 'skip' => 0, 'limit' => 0]);

        self::assertSame(['backwards' => false, 'skip' => 0, 'limit' => 20], $plan(1));
        self::assertSame(['backwards' => false, 'skip' => 20, 'limit' => 20], $plan(2));
        self::assertSame(['backwards' => true, 'skip' => 0, 'limit' => 20], $plan(5000), 'the last page reads as little as the first');
        self::assertSame(['backwards' => true, 'skip' => 20, 'limit' => 20], $plan(4999));
        self::assertSame(['backwards' => false, 'skip' => 0, 'limit' => 0], $plan(5001), 'past the end, nothing is read');
    }

    public function testAShortLastPageHoldsWhatIsLeft(): void
    {
        self::assertSame(['backwards' => true, 'skip' => 0, 'limit' => 7, 'anchor' => null], OrderSeek::page(3)->plan(47, 20));
        self::assertSame(['backwards' => true, 'skip' => 7, 'limit' => 20, 'anchor' => null], OrderSeek::page(2)->plan(47, 20));
    }
}
