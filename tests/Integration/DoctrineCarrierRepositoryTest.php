<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Shipping\Domain\CarrierRepository;
use OrillaCart\Shipping\Infrastructure\Doctrine\DoctrineCarrierRepository;
use OrillaCart\Tests\Fixtures\Shipping\CarrierRepositoryContract;

/** The carriers in MySQL, to the same contract as the tests' (InMemoryCarrierRepositoryTest). */
final class DoctrineCarrierRepositoryTest extends CarrierRepositoryContract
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

    protected function carriers(): CarrierRepository
    {
        return new DoctrineCarrierRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('carriers', 'name LIKE %s', 'Contract carrier %');
    }
}
