<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Domain\AttributeSetRepository;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Tests\Fixtures\Catalog\CatalogIds;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryAttributeSetRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductRepository;
use OrillaCart\Tests\Fixtures\Catalog\ProductRepositoryContract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' products, to the same contract as MySQL's (DoctrineProductRepositoryTest). */
final class InMemoryProductRepositoryTest extends ProductRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryProductRepository $products;
    private InMemoryAttributeSetRepository $sets;

    protected function setUp(): void
    {
        parent::setUp();
        $ids = new CatalogIds();
        $this->products = new InMemoryProductRepository($ids);
        $this->sets = new InMemoryAttributeSetRepository($ids);
        $this->products->transactions = $this->sets->transactions = $this->transactions = new ImmediateTransactions();
        $this->products->sets = $this->sets;
        $this->sets->products = $this->products;
    }

    protected function products(): ProductRepository
    {
        return $this->products;
    }

    protected function sets(): AttributeSetRepository
    {
        return $this->sets;
    }

    protected function maker(): int
    {
        return 7;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
