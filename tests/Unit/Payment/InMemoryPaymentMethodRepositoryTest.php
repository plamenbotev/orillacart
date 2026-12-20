<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Domain\PaymentMethodRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Payment\InMemoryPaymentMethodRepository;
use OrillaCart\Tests\Fixtures\Payment\PaymentMethodRepositoryContract;

/** The tests' payment methods, to the same contract as MySQL's (DoctrinePaymentMethodRepositoryTest). */
final class InMemoryPaymentMethodRepositoryTest extends PaymentMethodRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryPaymentMethodRepository $methods;

    protected function setUp(): void
    {
        $this->methods = new InMemoryPaymentMethodRepository();
        $this->methods->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function methods(): PaymentMethodRepository
    {
        return $this->methods;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
