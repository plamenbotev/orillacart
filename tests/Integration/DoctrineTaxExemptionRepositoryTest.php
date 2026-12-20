<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tax\Domain\TaxExemptionRepository;
use OrillaCart\Tax\Infrastructure\Doctrine\DoctrineTaxExemptionRepository;
use OrillaCart\Tests\Fixtures\Tax\TaxExemptionRepositoryContract;

/** The tax exemptions in MySQL, to the same contract as the tests' (InMemoryTaxExemptionRepositoryTest). */
final class DoctrineTaxExemptionRepositoryTest extends TaxExemptionRepositoryContract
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

    protected function exemptions(): TaxExemptionRepository
    {
        return new DoctrineTaxExemptionRepository($this->entities(), $this->loaded());
    }

    private function clean(): void
    {
        $this->deleteOwn('tax_exemptions', 'customer_id BETWEEN %d AND %d', self::CUSTOMER, self::CUSTOMER + 9);
    }
}
