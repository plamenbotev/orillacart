<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Domain\Refund;
use OrillaCart\Payment\Domain\RefundMethod;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrineRefundRepository;
use OrillaCart\Returns\Domain\ReturnRepository;
use OrillaCart\Returns\Infrastructure\Doctrine\DoctrineReturnRepository;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Returns\ReturnRepositoryContract;

/** The returns in MySQL, to the same contract as the tests' (InMemoryReturnRepositoryTest). */
final class DoctrineReturnRepositoryTest extends ReturnRepositoryContract
{
    use ContractInMySql;

    protected function tearDown(): void
    {
        // The test's returns and refunds go with its orders.
        $this->deleteOrders();
    }

    protected function returns(): ReturnRepository
    {
        return new DoctrineReturnRepository($this->entities());
    }

    /** A real refund of the order: the return's refund is a key to the refunds. */
    protected function refund(int $order): int
    {
        $refunds = new DoctrineRefundRepository($this->entities());
        $refund = new Refund($order, null, 'contract', RefundMethod::Provider, Money::of('5.00'), 'EUR', [], false, false, 'contract', null, new \DateTimeImmutable('2001-01-01 10:00:00', new \DateTimeZone('UTC')));
        $this->inTransaction(static fn() => $refunds->save($refund));

        return $refund->id();
    }
}
