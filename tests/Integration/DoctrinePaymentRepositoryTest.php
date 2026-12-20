<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Domain\PaymentRepository;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrinePaymentRepository;
use OrillaCart\Tests\Fixtures\Payment\PaymentRepositoryContract;

/** The payments in MySQL, to the same contract as the tests' (InMemoryPaymentRepositoryTest). */
final class DoctrinePaymentRepositoryTest extends PaymentRepositoryContract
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

    protected function payments(): PaymentRepository
    {
        return new DoctrinePaymentRepository($this->entities);
    }

    private function clean(): void
    {
        $this->removeRows('payments', 'order_id BETWEEN %d AND %d', self::ORDER, self::ORDER + 9);
    }
}
