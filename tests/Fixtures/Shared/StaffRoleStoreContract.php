<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\StaffRoleStore;
use PHPUnit\Framework\TestCase;

/**
 * Where the shop's staff roles are kept and changed, WordPress's and the tests' alike (PLAN 1160, design 78): the
 * narrower roles the shop ships and those the owner made, each with the shop's rights it holds in effect and only
 * those, a made role removed and a shipped one put back as shipped, and Shop manager never among them.
 */
abstract class StaffRoleStoreContract extends TestCase
{
    protected const string ORDER_DESK = 'orillacart_order_desk';

    abstract protected function store(): StaffRoleStore;

    /** A user is given the role. */
    abstract protected function heldByOne(string $slug): void;

    public function testTheShippedRolesAreListedAsShippedAndTheShopManagerIsNot(): void
    {
        $listed = $this->store()->listed();
        $desk = $this->role($listed, self::ORDER_DESK);

        self::assertSame('Order desk', $desk['name']);
        self::assertTrue($desk['shipped']);
        self::assertSame([Capability::ORDERS, Capability::VIEW_ORDERS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG], $desk['rights'], 'in effect, in the rights\' order');
        self::assertNotContains('orillacart_shop_manager', array_column($listed, 'slug'));
    }

    public function testARoleAddedHoldsOnlyTheShopsRightsItWasGiven(): void
    {
        $store = $this->store();
        $slug = $store->add('Contract packer', [Capability::ORDERS, 'manage_options', Capability::MANAGE_SHOP]);
        $other = $store->add('Contract counter', [Capability::VIEW_REPORTS]);

        self::assertMatchesRegularExpression('/^orillacart_role_[a-f0-9]{8}$/', $slug, 'as a made role is known by');
        self::assertNotSame($slug, $other);
        self::assertSame(['slug' => $slug, 'name' => 'Contract packer', 'rights' => [Capability::ORDERS, Capability::VIEW_ORDERS], 'shipped' => false, 'holders' => 0], $this->role($store->listed(), $slug), 'neither the site\'s capabilities nor a full manager\'s');
    }

    public function testAChangeGivesTheRoleItsNewNameAndRights(): void
    {
        $store = $this->store();
        $slug = $store->add('Contract packer', [Capability::ORDERS]);

        self::assertTrue($store->change($slug, 'Contract picker', [Capability::CATALOG, Capability::MANAGE_SHOP]));
        $role = $this->role($store->listed(), $slug);
        self::assertSame('Contract picker', $role['name']);
        self::assertSame([Capability::CATALOG, Capability::VIEW_CATALOG], $role['rights']);

        foreach (['orillacart_shop_manager', 'administrator', 'orillacart_nothing'] as $none) {
            self::assertFalse($store->change($none, 'Contract none', [Capability::ORDERS]), $none);
        }
    }

    public function testARoleKeepsAnAddOnsRightBesideTheShops(): void
    {
        $store = $this->store();
        $slug = $store->add('Contract host', [Capability::added('contract_host'), Capability::ORDERS, 'orillacart_addon_']);

        self::assertSame([Capability::ORDERS, Capability::VIEW_ORDERS, Capability::added('contract_host')], $this->role($store->listed(), $slug)['rights']);
        self::assertTrue($store->change($slug, 'Contract host', [Capability::ORDERS]));
        self::assertSame([Capability::ORDERS, Capability::VIEW_ORDERS], $this->role($store->listed(), $slug)['rights']);
    }

    public function testOnlyARoleTheOwnerMadeIsRemoved(): void
    {
        $store = $this->store();
        $slug = $store->add('Contract packer', [Capability::ORDERS]);

        self::assertFalse($store->remove(self::ORDER_DESK), 'a shipped one');
        self::assertFalse($store->remove('administrator'));
        self::assertTrue($store->remove($slug));
        self::assertNotContains($slug, array_column($store->listed(), 'slug'));
        self::assertFalse($store->remove($slug), 'gone already');
        self::assertContains(self::ORDER_DESK, array_column($store->listed(), 'slug'));
    }

    public function testOnlyAShippedRoleIsPutBackAsShipped(): void
    {
        $store = $this->store();
        $store->change(self::ORDER_DESK, 'Contract desk', [Capability::VIEW_REPORTS]);
        $slug = $store->add('Contract packer', [Capability::ORDERS]);

        self::assertTrue($store->restore(self::ORDER_DESK));
        $desk = $this->role($store->listed(), self::ORDER_DESK);
        self::assertSame('Order desk', $desk['name'], 'its shipped name too');
        self::assertSame([Capability::ORDERS, Capability::VIEW_ORDERS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG], $desk['rights']);
        self::assertFalse($store->restore($slug), 'one the owner made');
        self::assertFalse($store->restore('orillacart_nothing'));
    }

    public function testARoleTellsHowManyHaveIt(): void
    {
        $store = $this->store();
        $slug = $store->add('Contract packer', [Capability::ORDERS]);
        $this->heldByOne($slug);

        self::assertSame(1, $this->role($store->listed(), $slug)['holders']);
    }

    /**
     * @param list<array{slug: string, name: string, rights: list<string>, shipped: bool, holders: int}> $listed
     *
     * @return array{slug: string, name: string, rights: list<string>, shipped: bool, holders: int}
     */
    private function role(array $listed, string $slug): array
    {
        $role = array_find($listed, static fn(array $role): bool => $role['slug'] === $slug);
        self::assertNotNull($role, "{$slug} is listed");

        return $role;
    }
}
