<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrineProductRepository;
use OrillaCart\Tests\Fixtures\Catalog\ProductRepositoryContract;

/**
 * The products in MySQL, to the same contract as the tests' (InMemoryProductRepositoryTest). The run's products
 * have ids of their own block, with no post: what they hold (variations, attributes, SKUs, marks) goes with them.
 */
final class DoctrineProductRepositoryTest extends ProductRepositoryContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function products(): ProductRepository
    {
        return new DoctrineProductRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('products', 'id BETWEEN %d AND %d', $this->firstId(), $this->firstId() + 99);
    }
}
