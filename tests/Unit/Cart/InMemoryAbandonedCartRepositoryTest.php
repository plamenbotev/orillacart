<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Cart;

use OrillaCart\Cart\Domain\AbandonedCartRepository;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Tests\Fixtures\Cart\AbandonedCartRepositoryContract;
use OrillaCart\Tests\Fixtures\Cart\InMemoryAbandonedCartRepository;
use OrillaCart\Tests\Fixtures\Cart\InMemoryCartRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' carts left at checkout, to the same contract as MySQL's (DoctrineAbandonedCartRepositoryTest). */
final class InMemoryAbandonedCartRepositoryTest extends AbandonedCartRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryCartRepository $carts;
    private InMemoryAbandonedCartRepository $abandoned;

    protected function setUp(): void
    {
        $this->carts = new InMemoryCartRepository($this->transactions = new ImmediateTransactions());
        $this->abandoned = new InMemoryAbandonedCartRepository($this->carts);
        $this->abandoned->transactions = $this->transactions;
    }

    protected function abandoned(): AbandonedCartRepository
    {
        return $this->abandoned;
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
