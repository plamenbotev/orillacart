<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Platform\WordPress\Security\TransientRateLimiter;
use PHPUnit\Framework\TestCase;

/** The filter of the rate limits can raise or lower the shop's limits, not switch them off. */
final class RateLimitsFilterTest extends TestCase
{
    public function testAFilterChangesALimit(): void
    {
        self::assertSame([5, 60], TransientRateLimiter::limitOf(['coupons' => [5, 60]], 'coupons'));
    }

    public function testAGuardTheFilterDropsOrBreaksKeepsTheShopsLimit(): void
    {
        $own = TransientRateLimiter::limits()['coupons'];

        self::assertSame($own, TransientRateLimiter::limitOf([], 'coupons'), 'dropped');
        self::assertSame($own, TransientRateLimiter::limitOf(['coupons' => null], 'coupons'), 'emptied');
        self::assertSame($own, TransientRateLimiter::limitOf(['coupons' => [50, 0]], 'coupons'), 'no window');
        self::assertSame($own, TransientRateLimiter::limitOf(['coupons' => ['50', 3600]], 'coupons'), 'not a number');
        self::assertSame($own, TransientRateLimiter::limitOf(false, 'coupons'), 'the filter gave no list');
    }

    public function testAGuardOfAnAddOnIsCountedOnlyWithALimit(): void
    {
        self::assertNull(TransientRateLimiter::limitOf([], 'my_addon'));
        self::assertSame([3, 60], TransientRateLimiter::limitOf(['my_addon' => [3, 60]], 'my_addon'));
    }
}
