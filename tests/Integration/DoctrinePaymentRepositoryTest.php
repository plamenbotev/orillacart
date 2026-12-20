<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Domain\PaymentRepository;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrinePaymentRepository;
use OrillaCart\Tests\Fixtures\Payment\PaymentRepositoryContract;

/** The payments in MySQL, to the same contract as the tests' (InMemoryPaymentRepositoryTest). */
final class DoctrinePaymentRepositoryTest extends PaymentRepositoryContract
{
    use ContractInMySql;

    protected function tearDown(): void
    {
        // The test's rows go with its orders.
        $this->deleteOrders();
    }

    protected function payments(): PaymentRepository
    {
        return new DoctrinePaymentRepository($this->entities());
    }
}
