<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Shipping\Domain\ConsignmentRepository;
use OrillaCart\Shipping\Infrastructure\Doctrine\DoctrineConsignmentRepository;
use OrillaCart\Tests\Fixtures\Shipping\ConsignmentRepositoryContract;

/** The shipments in MySQL, to the same contract as the tests' (InMemoryConsignmentRepositoryTest). */
final class DoctrineConsignmentRepositoryTest extends ConsignmentRepositoryContract
{
    use ContractInMySql;

    protected function consignments(): ConsignmentRepository
    {
        return new DoctrineConsignmentRepository($this->entities());
    }
}
