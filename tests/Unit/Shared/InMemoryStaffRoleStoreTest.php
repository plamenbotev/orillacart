<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared;

use OrillaCart\Shared\Users\StaffRoleStore;
use OrillaCart\Tests\Fixtures\Shared\InMemoryStaffRoleStore;
use OrillaCart\Tests\Fixtures\Shared\StaffRoleStoreContract;

/** The tests' keeper of staff roles, to the same contract as WordPress's (WordPressStaffRoleStoreTest). */
final class InMemoryStaffRoleStoreTest extends StaffRoleStoreContract
{
    private InMemoryStaffRoleStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryStaffRoleStore();
    }

    protected function store(): StaffRoleStore
    {
        return $this->store;
    }

    protected function heldByOne(string $slug): void
    {
        $this->store->heldBy($slug, 1);
    }
}
