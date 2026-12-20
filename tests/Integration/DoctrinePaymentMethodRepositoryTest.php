<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Domain\PaymentMethodRepository;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrinePaymentMethodRepository;
use OrillaCart\Tests\Fixtures\Payment\PaymentMethodRepositoryContract;

/** The payment methods in MySQL, to the same contract as the tests' (InMemoryPaymentMethodRepositoryTest). */
final class DoctrinePaymentMethodRepositoryTest extends PaymentMethodRepositoryContract
{
    use OwnShopTransactions;

    private DoctrinePaymentMethodRepository $methods;

    protected function setUp(): void
    {
        $this->openEntities();
        $this->methods = new DoctrinePaymentMethodRepository($this->entities);
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function methods(): PaymentMethodRepository
    {
        return $this->methods;
    }

    private function clean(): void
    {
        $this->removeRows('payment_methods', 'gateway LIKE %s', 'contract\\_1160\\_%');
    }
}
