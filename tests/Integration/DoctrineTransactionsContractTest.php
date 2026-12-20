<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use OrillaCart\Shipping\Infrastructure\Doctrine\DoctrineShippingClassRepository;
use OrillaCart\Tests\Fixtures\Shared\TransactionsContract;

/** The shop's transactions in MySQL, to the same contract as the tests' (ImmediateTransactionsTest). */
final class DoctrineTransactionsContractTest extends TransactionsContract
{
    use ContractInMySql;

    private ?DoctrineTransactions $shop = null;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function shopTransactions(): Transactions
    {
        // As the container makes them: what waits is the database handle's.
        return $this->shop ??= new DoctrineTransactions($this->entities(), new AfterCommit($this->entities()));
    }

    protected function classes(): ShippingClassRepository
    {
        return new DoctrineShippingClassRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('shipping_classes', 'name LIKE %s', self::PREFIX . '%');
    }
}
