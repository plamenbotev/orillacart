<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Shipping\Domain\ConsignmentRepository;
use OrillaCart\Shipping\Infrastructure\Doctrine\DoctrineConsignmentRepository;
use OrillaCart\Tests\Fixtures\Shipping\ConsignmentRepositoryContract;

/** The shipments in MySQL, to the same contract as the tests' (InMemoryConsignmentRepositoryTest). */
final class DoctrineConsignmentRepositoryTest extends ConsignmentRepositoryContract
{
    use RereadEntities;

    protected function setUp(): void
    {
        $this->clean();
        // The shipments name no order: the repository is under test, not the order's foreign key.
        $this->entities()->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
    }

    protected function tearDown(): void
    {
        $this->entities()->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        $this->clean();
    }

    protected function consignments(): ConsignmentRepository
    {
        return new DoctrineConsignmentRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('consignments', 'order_id BETWEEN ' . self::ORDER . ' AND ' . (self::ORDER + 2));
    }
}
