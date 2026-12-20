<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductRepository;
use OrillaCart\Tests\Fixtures\Catalog\ProductRepositoryContract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' products, to the same contract as MySQL's (DoctrineProductRepositoryTest). */
final class InMemoryProductRepositoryTest extends ProductRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryProductRepository $products;

    protected function setUp(): void
    {
        parent::setUp();
        $this->products = new InMemoryProductRepository();
        $this->products->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function products(): ProductRepository
    {
        return $this->products;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
