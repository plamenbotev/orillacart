<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Domain\RefundRepository;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrineRefundRepository;
use OrillaCart\Tests\Fixtures\Payment\RefundRepositoryContract;

/** The refunds in MySQL, to the same contract as the tests' (InMemoryRefundRepositoryTest). */
final class DoctrineRefundRepositoryTest extends RefundRepositoryContract
{
    use ContractInMySql;

    protected function tearDown(): void
    {
        // The test's rows go with its orders.
        $this->deleteOrders();
    }

    protected function refunds(): RefundRepository
    {
        return new DoctrineRefundRepository($this->entities());
    }
}
