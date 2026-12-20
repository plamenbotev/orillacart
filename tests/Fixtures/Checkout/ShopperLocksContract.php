<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Checkout;

use OrillaCart\Checkout\Application\ShopperLocks;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of shoppers' turns does, the database's and the tests' alike (PLAN 1160): a request holds a
 * shopper's turn, again as often as it asks, while another request waits for it in vain; shoppers do not wait for
 * one another; and once the request lets go of all it holds, another may take them.
 */
abstract class ShopperLocksContract extends TestCase
{
    abstract protected function locks(): ShopperLocks;

    /** Another request takes the shopper's turn now, without waiting; whether it got it. */
    abstract protected function takenElsewhere(string $who): bool;

    /** Another request lets go of what it took. */
    abstract protected function releasedElsewhere(): void;

    public function testATurnHeldIsHeldAgainAndOthersWaitInVainUntilItIsLetGo(): void
    {
        $locks = $this->locks();
        $ann = 'email:contract-1160-' . bin2hex(random_bytes(4));
        $bob = 'customer:contract-1160-' . bin2hex(random_bytes(4));

        self::assertTrue($locks->hold($ann));
        self::assertTrue($locks->hold($ann), 'again, by the request that holds it');
        self::assertFalse($this->takenElsewhere($ann), 'not by another request');
        self::assertTrue($this->takenElsewhere($bob), 'shoppers do not wait for one another');
        $this->releasedElsewhere();

        $locks->releaseAll();
        self::assertTrue($this->takenElsewhere($ann), 'let go: another request takes it');
        self::assertFalse($this->locks()->hold($ann), 'and this one waits in vain while the other holds it');
        $this->releasedElsewhere();
        self::assertTrue($locks->hold($ann), 'once the other let go');
        $locks->releaseAll();
    }
}
