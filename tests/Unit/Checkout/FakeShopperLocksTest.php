<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Checkout\Application\ShopperLocks;
use OrillaCart\Tests\Fixtures\Checkout\FakeShopperLocks;
use OrillaCart\Tests\Fixtures\Checkout\ShopperLocksContract;

/** The tests' shoppers' turns, to the same contract as the database's (DatabaseShopperLocksTest). */
final class FakeShopperLocksTest extends ShopperLocksContract
{
    private FakeShopperLocks $locks;

    protected function setUp(): void
    {
        $this->locks = new FakeShopperLocks();
    }

    protected function locks(): ShopperLocks
    {
        return $this->locks;
    }

    protected function takenElsewhere(string $who): bool
    {
        if (\in_array($who, $this->locks->holding, true)) {
            return false;
        }
        $this->locks->busy[] = $who;

        return true;
    }

    protected function releasedElsewhere(): void
    {
        $this->locks->busy = [];
    }
}
