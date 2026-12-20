<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Security\WordPressStaffRoles;
use OrillaCart\Shared\Users\StaffRoles;
use OrillaCart\Tests\Fixtures\Shared\StaffRolesContract;

/** The shop's staff roles as WordPress keeps them, to the same contract as the tests' (FixedStaffRolesTest). */
final class WordPressStaffRolesTest extends StaffRolesContract
{
    /** @var list<array{string, string}> the capabilities given to the shop's roles: slug, capability */
    private array $granted = [];
    /** @var list<string> */
    private array $siteRoles = [];

    protected function setUp(): void
    {
        // The order desk as the shop ships it.
        new WordPressStaffRoles()->restore(self::ORDER_DESK);
    }

    protected function tearDown(): void
    {
        foreach ($this->granted as [$slug, $capability]) {
            get_role($slug)?->remove_cap($capability);
        }
        foreach ($this->siteRoles as $slug) {
            remove_role($slug);
        }
    }

    protected function roles(): StaffRoles
    {
        return new WordPressStaffRoles();
    }

    protected function grantOutsideTheShop(string $slug, string $capability): void
    {
        $role = get_role($slug);
        self::assertNotNull($role);
        $role->add_cap($capability);
        $this->granted[] = [$slug, $capability];
    }

    protected function siteRole(array $capabilities): string
    {
        $slug = 'contract_site_role_' . bin2hex(random_bytes(4));
        add_role($slug, 'Contract site role', array_fill_keys($capabilities, true));
        $this->siteRoles[] = $slug;

        return $slug;
    }
}
