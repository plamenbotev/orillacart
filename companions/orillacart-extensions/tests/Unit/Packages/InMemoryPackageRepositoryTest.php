<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Packages\PackageRepositoryContract;
use OrillaCartExtensions\Tests\Fixtures\Packages\PackageRows;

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
