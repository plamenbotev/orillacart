<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Returns;

use OrillaCart\Returns\Domain\ReturnRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Returns\InMemoryReturnRepository;
use OrillaCart\Tests\Fixtures\Returns\ReturnRepositoryContract;

/** The tests' returns, to the same contract as MySQL's (DoctrineReturnRepositoryTest). */
final class InMemoryReturnRepositoryTest extends ReturnRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryReturnRepository $returns;

    protected function setUp(): void
    {
        $this->returns = new InMemoryReturnRepository($this->transactions = new ImmediateTransactions());
    }

    protected function returns(): ReturnRepository
    {
        return $this->returns;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
