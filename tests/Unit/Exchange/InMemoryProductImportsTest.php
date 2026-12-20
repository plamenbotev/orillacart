<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Exchange;

use OrillaCart\Exchange\Domain\ProductImportRepository;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryProductImports;
use OrillaCart\Tests\Fixtures\Exchange\ProductImportRepositoryContract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' product imports, to the same contract as MySQL's (DoctrineProductImportsTest). */
final class InMemoryProductImportsTest extends ProductImportRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryProductImports $imports;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->imports = new InMemoryProductImports();
        $this->imports->transactions = $this->transactions;
    }

    protected function imports(): ProductImportRepository
    {
        return $this->imports;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
