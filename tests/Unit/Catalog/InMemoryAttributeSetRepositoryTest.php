<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Domain\AttributeSetRepository;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Tests\Fixtures\Catalog\AttributeSetRepositoryContract;
use OrillaCart\Tests\Fixtures\Catalog\CatalogIds;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryAttributeSetRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' attribute sets, to the same contract as MySQL's (DoctrineAttributeSetRepositoryTest). */
final class InMemoryAttributeSetRepositoryTest extends AttributeSetRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryAttributeSetRepository $sets;
    private InMemoryProductRepository $products;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transactions = new ImmediateTransactions();
        $ids = new CatalogIds();
        $this->products = new InMemoryProductRepository($ids);
        $this->products->transactions = $this->transactions;
        $this->sets = new InMemoryAttributeSetRepository($ids);
        $this->sets->transactions = $this->transactions;
        $this->sets->products = $this->products;
        $this->products->sets = $this->sets;
    }

    protected function sets(): AttributeSetRepository
    {
        return $this->sets;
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
