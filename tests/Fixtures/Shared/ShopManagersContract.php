<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\ShopManagers;
use PHPUnit\Framework\TestCase;

/**
 * What every source of who works in the shop does, WordPress's and the tests' alike (PLAN 1160, design 78): a right
 * held gives what it gives in effect (changing includes looking, a full manager every right, any right works in the
 * shop), nothing more; a user who is gone, or never was, holds nothing.
 */
abstract class ShopManagersContract extends TestCase
{
    /** Asked after the users the test makes. */
    abstract protected function shopManagers(): ShopManagers;

    /**
     * A user of the site holding exactly these capabilities outright, of no role.
     *
     * @param list<string> $capabilities
     */
    abstract protected function user(array $capabilities): int;

    /** A user who was there and is gone. */
    abstract protected function gone(): int;

    public function testARightGivesWhatItGivesInEffectAndNothingMore(): void
    {
        $nobody = $this->user([]);
        $staff = $this->user([Capability::STAFF]);
        $desk = $this->user([Capability::ORDERS]);
        $full = $this->user([Capability::MANAGE_SHOP]);
        $writer = $this->user(['edit_posts']);
        $managers = $this->shopManagers();

        self::assertFalse($managers->manages($nobody), 'a user without rights');
        self::assertFalse($managers->holds($nobody, Capability::VIEW_ORDERS));
        self::assertTrue($managers->manages($staff), 'staff without a right yet');
        self::assertFalse($managers->holds($staff, Capability::VIEW_ORDERS), 'and nothing more');
        self::assertTrue($managers->manages($desk), 'any right works in the shop');
        self::assertTrue($managers->holds($desk, Capability::ORDERS));
        self::assertTrue($managers->holds($desk, Capability::VIEW_ORDERS), 'changing includes looking');
        self::assertFalse($managers->holds($desk, Capability::REFUNDS));
        self::assertFalse($managers->holds($desk, Capability::SETTINGS));
        self::assertFalse($managers->holds($desk, Capability::MANAGE_SHOP));
        self::assertTrue($managers->manages($full));
        foreach (Capability::all() as $right) {
            self::assertTrue($managers->holds($full, $right), "a full manager holds {$right}");
        }
        self::assertFalse($managers->manages($writer), 'a right of WordPress is not the shop\'s');
        self::assertTrue($managers->holds($writer, 'edit_posts'), 'but held');
        self::assertFalse($managers->holds($writer, Capability::VIEW_CATALOG));
    }

    public function testAUserWhoIsGoneOrNeverWasHoldsNothing(): void
    {
        $gone = $this->gone();
        $managers = $this->shopManagers();

        foreach ([$gone, 0, -1] as $id) {
            self::assertFalse($managers->manages($id), "user {$id}");
            self::assertFalse($managers->holds($id, Capability::VIEW_ORDERS), "user {$id}");
        }
    }
}
