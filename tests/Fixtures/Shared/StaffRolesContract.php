<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\StaffRoles;
use PHPUnit\Framework\TestCase;

/**
 * The shop's staff roles as an API key held to one is given them, WordPress's and the tests' alike (PLAN 1160,
 * design 78): Shop manager first and holding every right, a narrower role the shop's rights it holds in effect and
 * nothing else, whatever a role editor gave it since, and a role of the site that is not the shop's is none. A fake
 * that gave more would hide a key that reaches past its role.
 */
abstract class StaffRolesContract extends TestCase
{
    protected const string MANAGER = 'orillacart_shop_manager';
    protected const string ORDER_DESK = 'orillacart_order_desk';

    abstract protected function roles(): StaffRoles;

    /** A role editor, or a hand in the database, gives the shop's role a capability. */
    abstract protected function grantOutsideTheShop(string $slug, string $capability): void;

    /**
     * A role of the site, not of the shop's, that holds these capabilities.
     *
     * @param list<string> $capabilities
     *
     * @return string its slug
     */
    abstract protected function siteRole(array $capabilities): string;

    public function testTheShopManagerIsTheWidestAndHoldsEveryRight(): void
    {
        $roles = $this->roles();
        $manager = $roles->find(self::MANAGER);

        self::assertNotNull($manager);
        self::assertSame(self::MANAGER, $roles->all()[0]['slug'] ?? null, 'the widest first');
        self::assertSame([], array_values(array_diff(Capability::all(), $manager['capabilities'])));
    }

    public function testANarrowerRoleHoldsItsRightsInEffectAndNoMore(): void
    {
        $desk = $this->roles()->find(self::ORDER_DESK);

        self::assertNotNull($desk);
        self::assertSame('Order desk', $desk['name']);
        foreach ([Capability::ACCOUNT, Capability::ORDERS, Capability::VIEW_ORDERS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG, Capability::STAFF] as $capability) {
            self::assertContains($capability, $desk['capabilities']);
        }
        foreach ([Capability::REFUNDS, Capability::SETTINGS, Capability::MANAGE_SHOP, 'manage_options'] as $capability) {
            self::assertNotContains($capability, $desk['capabilities']);
        }
    }

    public function testWhatANarrowerRoleWasGivenOutsideTheShopIsNotGivenOn(): void
    {
        foreach (['manage_options', 'edit_users', Capability::MANAGE_SHOP] as $capability) {
            $this->grantOutsideTheShop(self::ORDER_DESK, $capability);
        }
        $desk = $this->roles()->find(self::ORDER_DESK);

        self::assertNotNull($desk);
        foreach (['manage_options', 'edit_users', Capability::MANAGE_SHOP, Capability::SETTINGS] as $capability) {
            self::assertNotContains($capability, $desk['capabilities'], 'never the site\'s settings, never everything');
        }
        self::assertContains(Capability::ORDERS, $desk['capabilities'], 'its own still');
    }

    public function testARoleIsFoundWithTheAddOnsRightsItHolds(): void
    {
        $this->grantOutsideTheShop(self::ORDER_DESK, Capability::added('contract_host'));

        self::assertContains(Capability::added('contract_host'), $this->roles()->find(self::ORDER_DESK)['capabilities'] ?? []);
    }

    public function testARoleNotTheShopsIsNone(): void
    {
        $roles = $this->roles();
        $site = $this->siteRole([Capability::ACCOUNT, Capability::MANAGE_SHOP]);

        foreach ([$site, 'administrator', 'orillacart_nothing', ''] as $slug) {
            self::assertNull($roles->find($slug), $slug);
        }
        self::assertNotContains($site, array_column($roles->all(), 'slug'));
    }

    public function testEveryRoleListedIsTheOneFound(): void
    {
        $roles = $this->roles();
        $all = $roles->all();

        self::assertSame(array_values(array_unique(array_column($all, 'slug'))), array_column($all, 'slug'), 'each once');
        foreach ($all as $role) {
            self::assertSame($role, $roles->find($role['slug']));
        }
    }
}
