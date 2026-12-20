<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Exchange\Domain\ProductImportRepository;
use OrillaCart\Exchange\Infrastructure\Doctrine\DoctrineProductImports;
use OrillaCart\Tests\Fixtures\Exchange\ProductImportRepositoryContract;

/** The product imports in MySQL, to the same contract as the tests' (InMemoryProductImportsTest). */
final class DoctrineProductImportsTest extends ProductImportRepositoryContract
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

    protected function imports(): ProductImportRepository
    {
        return new DoctrineProductImports($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('product_imports', 'file_key LIKE %s', self::KEY . '%');
    }
}
