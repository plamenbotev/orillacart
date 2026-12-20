<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tax\Domain\TaxGroupRepository;
use OrillaCart\Tax\Infrastructure\Doctrine\DoctrineTaxGroupRepository;
use OrillaCart\Tests\Fixtures\Tax\TaxGroupRepositoryContract;

/** The tax groups in MySQL, to the same contract as the tests' (InMemoryTaxGroupRepositoryTest). */
final class DoctrineTaxGroupRepositoryTest extends TaxGroupRepositoryContract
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

    protected function taxGroups(): TaxGroupRepository
    {
        return new DoctrineTaxGroupRepository($this->entities());
    }

    private function clean(): void
    {
        // Their rates go with them (the key's ON DELETE CASCADE).
        $this->deleteOwn('tax_groups', 'name LIKE %s', 'Contract tax %');
    }
}
