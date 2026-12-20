<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\AlertedStock;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the items the shop was told are low does, the site's and the tests' alike (PLAN 1160): none
 * until remembered, then those remembered last, in their order.
 */
abstract class AlertedStockContract extends TestCase
{
    abstract protected function alerted(): AlertedStock;

    public function testThoseRememberedLastInTheirOrder(): void
    {
        $alerted = $this->alerted();
        self::assertSame([], $alerted->keys());

        $alerted->remember(['product:12@1', 'variation:40@2', 'product:3@1']);
        self::assertSame(['product:12@1', 'variation:40@2', 'product:3@1'], $alerted->keys());

        $alerted->remember(['variation:40@2']);
        self::assertSame(['variation:40@2'], $alerted->keys(), 'the later replace the earlier');

        $alerted->remember([]);
        self::assertSame([], $alerted->keys());
    }
}
