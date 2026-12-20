<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Customers;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Tests\Fixtures\Customers\AccountsContract;
use OrillaCart\Tests\Fixtures\Customers\InMemoryAccounts;

/** The tests' customer accounts, to the same contract as WordPress's users (WordPressAccountsTest). */
final class InMemoryAccountsTest extends AccountsContract
{
    private InMemoryAccounts $accounts;

    protected function setUp(): void
    {
        $this->accounts = new InMemoryAccounts();
    }

    protected function accounts(): Accounts
    {
        return $this->accounts;
    }

    protected function staff(string $email): int
    {
        $id = $this->accounts->add($email);
        $this->accounts->staff[] = $id;

        return $id;
    }
}
