<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\WordPress;

use OrillaCart\Shared\WordPress\WordPressIds;
use PHPUnit\Framework\TestCase;

/** The ids a list given to WordPress may hold (PLAN 1200): absint() would read -5 as 5. */
final class WordPressIdsTest extends TestCase
{
    public function testOnlyIdsAPostOrUserCanHaveEachOnceInTheirOrder(): void
    {
        self::assertSame([7, 3], WordPressIds::only([7, -5, 0, 3, 7, -7]));
        self::assertSame([], WordPressIds::only([-1, 0]));
    }
}
