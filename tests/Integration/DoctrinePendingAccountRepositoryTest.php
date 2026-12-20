<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Domain\PendingAccountRepository;
use OrillaCart\Customers\Infrastructure\Doctrine\DoctrinePendingAccountRepository;
use OrillaCart\Tests\Fixtures\Customers\PendingAccountRepositoryContract;

/** The accounts waiting for their link in MySQL, to the same contract as the tests' (InMemoryPendingAccountsTest). */
final class DoctrinePendingAccountRepositoryTest extends PendingAccountRepositoryContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function pendingAccounts(): PendingAccountRepository
    {
        return new DoctrinePendingAccountRepository($this->entities(), $this->loaded());
    }

    private function clean(): void
    {
        $this->deleteOwn('pending_accounts', 'email LIKE %s', 'contract-1160-%');
    }
}
