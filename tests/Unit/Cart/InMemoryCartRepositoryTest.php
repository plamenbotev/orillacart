<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Cart;

use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Tests\Fixtures\Cart\CartRepositoryContract;
use OrillaCart\Tests\Fixtures\Cart\InMemoryCartRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' carts, to the same contract as MySQL's (DoctrineCartRepositoryTest). */
final class InMemoryCartRepositoryTest extends CartRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryCartRepository $carts;

    protected function setUp(): void
    {
        $this->carts = new InMemoryCartRepository($this->transactions = new ImmediateTransactions());
    }

    protected function carts(): CartRepository
    {
        return $this->carts;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
