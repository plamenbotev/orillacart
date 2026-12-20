<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Domain\RefundRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Payment\InMemoryRefundRepository;
use OrillaCart\Tests\Fixtures\Payment\RefundRepositoryContract;

/** The tests' refunds, to the same contract as MySQL's (DoctrineRefundRepositoryTest). */
final class InMemoryRefundRepositoryTest extends RefundRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryRefundRepository $refunds;

    protected function setUp(): void
    {
        $this->refunds = new InMemoryRefundRepository($this->transactions = new ImmediateTransactions());
    }

    protected function refunds(): RefundRepository
    {
        return $this->refunds;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
