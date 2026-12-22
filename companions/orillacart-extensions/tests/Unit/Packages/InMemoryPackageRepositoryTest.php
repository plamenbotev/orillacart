<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCart\Tests\Fixtures\Packages\PackageRepositoryContract;
use OrillaCart\Tests\Fixtures\Packages\PackageRows;

/** The tests' extensions, to the same contract as the database's (DatabasePackageRepositoryTest). */
final class InMemoryPackageRepositoryTest extends PackageRepositoryContract
{
    private ImmediateTransactions $transactions;
    private PackageRows $rows;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->rows = new PackageRows();
    }

    protected function packages(): PackageRepository
    {
        return new InMemoryPackageRepository($this->transactions, $this->rows);
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
