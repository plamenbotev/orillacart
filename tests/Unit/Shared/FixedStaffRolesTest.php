<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared;

use OrillaCart\Shared\Users\StaffRoles;
use OrillaCart\Tests\Fixtures\Shared\FixedStaffRoles;
use OrillaCart\Tests\Fixtures\Shared\StaffRolesContract;

/** The tests' staff roles, to the same contract as WordPress's (WordPressStaffRolesTest). */
final class FixedStaffRolesTest extends StaffRolesContract
{
    private FixedStaffRoles $roles;

    protected function setUp(): void
    {
        $this->roles = new FixedStaffRoles();
    }

    protected function roles(): StaffRoles
    {
        return $this->roles;
    }

    protected function grantOutsideTheShop(string $slug, string $capability): void
    {
        $this->roles->roles[$slug]['capabilities'][] = $capability;
    }

    protected function siteRole(array $capabilities): string
    {
        // Not one of the shop's: the tests' roles know of none but theirs.
        return 'contract_site_role';
    }
}
