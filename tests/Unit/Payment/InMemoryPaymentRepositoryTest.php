<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Domain\PaymentRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Payment\InMemoryPaymentRepository;
use OrillaCart\Tests\Fixtures\Payment\PaymentRepositoryContract;

/** The tests' payments, to the same contract as MySQL's (DoctrinePaymentRepositoryTest). */
final class InMemoryPaymentRepositoryTest extends PaymentRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryPaymentRepository $payments;

    protected function setUp(): void
    {
        $this->payments = new InMemoryPaymentRepository($this->transactions = new ImmediateTransactions());
    }

    protected function payments(): PaymentRepository
    {
        return $this->payments;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
