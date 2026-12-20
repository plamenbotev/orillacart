<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Domain\RefundRepository;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrineRefundRepository;
use OrillaCart\Tests\Fixtures\Payment\RefundRepositoryContract;

/** The refunds in MySQL, to the same contract as the tests' (InMemoryRefundRepositoryTest). */
final class DoctrineRefundRepositoryTest extends RefundRepositoryContract
{
    use OwnShopTransactions;

    protected function setUp(): void
    {
        $this->openEntities();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function refunds(): RefundRepository
    {
        return new DoctrineRefundRepository($this->entities);
    }

    private function clean(): void
    {
        $this->removeRows('refunds', 'order_id BETWEEN %d AND %d', self::ORDER, self::ORDER + 9);
    }
}
